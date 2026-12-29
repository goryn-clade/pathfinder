<?php /** @noinspection PhpUndefinedMethodInspection */

/**
 * Created by PhpStorm.
 * User: Exodus
 * Date: 23.01.2016
 * Time: 17:18
 *
 * Handles access to EVE-Online "ESI API" and "SSO" oAuth 2.0 functions
 * - Add your API credentials in "environment.ini"
 * - Check "PATHFINDER.API" in "pathfinder.ini" for correct API URLs
 */

namespace Exodus4D\Pathfinder\Controller\Ccp;

use Exodus4D\Pathfinder\Controller;
use Exodus4D\Pathfinder\Controller\Api as Api;
use Exodus4D\Pathfinder\Model\Pathfinder;
use Exodus4D\Pathfinder\Lib;
use Firebase\JWT\JWT;
use Firebase\JWT\JWK;

class Sso extends Api\User{

    /**
     * @var int timeout (seconds) for API calls
     */
    const SSO_TIMEOUT                               = 4;

    /**
     * timeout (seconds) for the "refresh_token" revoke request on logout
     */
    const SSO_REVOKE_TIMEOUT                        = 3;

    /**
     * actions the "GET /sso/@action" route may call
     * -> the route would otherwise reach every public method of this class and its parents
     */
    const GET_ACTIONS                               = ['requestauthorization', 'requestadminauthorization', 'callbackauthorization'];

    /**
     * SSO endpoints are pre-authentication by definition - skip the Api\User auth guard.
     * Only the actions in GET_ACTIONS answer on "GET /sso/@action", all others are 404.
     */
    #[\Override]
    public function beforeroute(\Base $f3, array $params): bool {
        // PHP method names are case-insensitive -> compare lowercase
        if(isset($params['action']) && !in_array(strtolower((string)$params['action']), self::GET_ACTIONS, true)){
            $f3->error(404);
            return false;
        }
        return Controller\Controller::beforeroute($f3, $params);
    }

    // SSO specific session keys
    const SESSION_KEY_SSO                           = 'SESSION.SSO';
    const SESSION_KEY_SSO_ERROR                     = 'SESSION.SSO.ERROR';
    const SESSION_KEY_SSO_STATE                     = 'SESSION.SSO.STATE';
    const SESSION_KEY_SSO_FROM                      = 'SESSION.SSO.FROM';

    // F3 cache key for CCP JWKS — avoids fetching on every login callback
    const JWKS_CACHE_KEY                            = 'sso_jwks_keyset';
    const JWKS_CACHE_TTL                            = 3600;
    // label for deriving the JWKS cache HMAC sub-key from TOKEN_ENCRYPTION_KEY
    const JWKS_CACHE_HMAC_LABEL                     = 'pathfinder-jwks-cache-hmac-v1';

    // error messages
    const ERROR_CCP_SSO_URL                         = 'Invalid "ENVIRONMENT.[ENVIRONMENT].CCP_SSO_URL" url. %s';
    const ERROR_CCP_CLIENT_ID                       = 'Missing "ENVIRONMENT.[ENVIRONMENT].CCP_SSO_CLIENT_ID".';
    const ERROR_ACCESS_TOKEN                        = 'Unable to get a valid "access_token. %s';
    const ERROR_VERIFY_CHARACTER                    = 'Unable to verify character data. %s';
    const ERROR_LOGIN_FAILED                        = 'Failed authentication due to technical problems: %s';
    const ERROR_CHARACTER_VERIFICATION              = 'Character verification failed by CCP SSO';
    const ERROR_CHARACTER_DATA                      = 'Failed to load characterData from ESI';
    const ERROR_CHARACTER_FORBIDDEN                 = 'Character "%s" is not authorized to log in. Reason: %s';
    const ERROR_SERVICE_TIMEOUT                     = 'CCP SSO service timeout (%ss). Try again later';
    const ERROR_COOKIE_LOGIN                        = 'Login from Cookie failed (data not found). Please retry by CCP SSO';
    const ERROR_COOKIE_LOGIN_TOKEN                  = 'Character switch failed (request expired). Please try again';
    const ERROR_CCP_JWK_CLAIM                       = 'Invalid "ENVIRONMENT.[ENVIRONMENT].CCP_SSO_JWK_CLAIM" url. %s';
    const ERROR_TOKEN_VERIFICATION                  = 'Could not validate the authenticity of the Access Token';
    const ERROR_REVOKE_TOKEN                        = 'Warning: revoke of "refresh_token" failed for character #%s (logout continues): %s';
    const WARNING_JWKS_CACHE_HMAC                   = 'Warning: cached CCP JWKS has a missing or invalid HMAC (tampered, or cached by an older version). Discarded and refetched. %s';

    /**
     * redirect user to CCP SSO page and request authorization
     * -> cf. Controller->getCookieCharacters() ( equivalent cookie based login)
     * @param \Base $f3
     */
    public function requestAdminAuthorization(\Base $f3) : void {
        // store browser tabId to be "targeted" after login
        $f3->set(self::SESSION_KEY_SSO_FROM, 'admin');

        $scopes = self::getScopesByAuthType('admin');
        $this->rerouteAuthorization($f3, $scopes, 'admin');
    }

    /**
     * redirect user to CCP SSO page and request authorization
     * -> cf. Controller->getCookieCharacters() ( equivalent cookie based login)
     * @param \Base $f3
     * @throws \Exception
     */
    public function requestAuthorization(\Base $f3) : void {
        // character switch changes the logged in character (CSRF) -> only for:
        // -> POST with session token (click on "switch" / "new tab")
        // -> GET navigation the browser marks as same-origin (Fetch Metadata), e.g. "open link in new tab"
        // -> any other GET (e.g. "new character", characterId=-1, cross-site links) only redirects to CCP SSO
        $isPost = $f3->get('VERB') === 'POST';
        if($isPost && !self::isValidCsrfPost($f3)){
            // missing or stale token (e.g. a map tab older than the last switch) -> back to map with an error
            $f3->set(self::SESSION_KEY_SSO_ERROR, self::ERROR_COOKIE_LOGIN_TOKEN);
            $f3->reroute(['map', ['*' => '']]);
            return;
        }
        $isSwitch = $isPost || (
            $f3->get('HEADERS.Sec-Fetch-Site') === 'same-origin' &&
            $f3->get('HEADERS.Sec-Fetch-Mode') === 'navigate'
        );
        $params = $f3->get($isPost ? 'POST' : 'GET');

        if(
            isset($params['characterId']) &&
            ( $activeCharacter = $this->getCharacter() )
        ){
            // authentication restricted to a characterId -------------------------------------------------------------
            // restrict login to this characterId e.g. for character switch on map page
            $characterId = is_string($params['characterId']) ? (int)trim($params['characterId']) : 0;

            /**
             * @var Pathfinder\CharacterModel $character
             */
            $character = Pathfinder\AbstractPathfinderModel::getNew('CharacterModel');
            if($isSwitch){
                $character->getById($characterId, 0);
            }

            // check if character is valid and exists
            if(
                $isSwitch &&
                $character->valid() &&
                $character->hasUserCharacter() &&
                ($activeCharacter->getUser()->_id === $character->getUser()->_id)
            ){
                // requested character belongs to current user
                // -> update character vom ESI (e.g. corp changed,..)
                $updateStatus = $character->updateFromESI();

                if( empty($updateStatus) ){

                    // make sure character data is up2date!
                    // -> this is not the case if e.g. userCharacters was removed "ownerHash" changed...
                    $character->getById($character->_id);

                    $character->updateAffiliation();

                    if(
                        $character->hasUserCharacter() &&
                        ($character->isAuthorized() === 'OK')
                    ){
                        // keep the CSRF token: other map tabs of this session still hold it
                        // (loginByCharacter() replaces it because the login page prints it)
                        $csrfToken = $f3->get(self::SESSION_KEY_CSRF_TOKEN);
                        if($this->loginByCharacter($character)){
                            $f3->set(self::SESSION_KEY_CSRF_TOKEN, $csrfToken);

                            // set "login" cookie
                            $this->setLoginCookie($character);

                            // route to "map"
                            $f3->reroute(['map', ['*' => '']]);
                        }
                    }
                }
            }

            // redirect to map map page on successful login
            $f3->set(self::SESSION_KEY_SSO_FROM, 'map');
        }

        // redirect to CCP SSO ----------------------------------------------------------------------------------------
        $scopes = self::getScopesByAuthType();
        $this->rerouteAuthorization($f3, $scopes);
    }

    /**
     * redirect user to CCPs SSO page
     * @param \Base $f3
     * @param array<string, mixed> $scopes
     * @param string $rootAlias
     */
    private function rerouteAuthorization(\Base $f3,  $scopes = [], string $rootAlias = 'login'): void{
        if( !empty( Controller\Controller::getEnvironmentData('CCP_SSO_CLIENT_ID') ) ){
            // used for "state" check between request and callback
            $state = bin2hex(random_bytes(32));
            // PKCE (RFC 7636): gated by env flag for runtime kill-switch
            $usePkce = (bool)(int)(Controller\Controller::getEnvironmentData('CCP_SSO_USE_PKCE') ?? 1);
            $pkceVerifier = '';
            if ($usePkce) {
                // 32 bytes -> exactly 43 base64url chars (RFC 7636 §4.1 minimum). Do not reduce.
                $pkceVerifier  = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
                $pkceChallenge = rtrim(strtr(base64_encode(hash('sha256', $pkceVerifier, true)), '+/', '-_'), '=');
            }
            $stateMap = (array)($f3->get(self::SESSION_KEY_SSO_STATE) ?: []);
            // Drop any entries that aren't well-formed (e.g. legacy scalar value from
            // an in-flight session pre-upgrade). Keeps the uasort below well-defined.
            $stateMap = array_filter($stateMap, fn($v) => is_array($v) && isset($v['createdAt']));
            if(count($stateMap) >= 5){
                uasort($stateMap, fn($a, $b) => $a['createdAt'] <=> $b['createdAt']);
                $stateMap = array_slice($stateMap, -4, null, true);
            }
            $stateMap[$state] = [
                'from'         => (string)($f3->get(self::SESSION_KEY_SSO_FROM) ?: ''),
                'createdAt'    => time(),
                'pkceVerifier' => $pkceVerifier,
            ];
            $f3->set(self::SESSION_KEY_SSO_STATE, $stateMap);

            $urlParams = [
                'response_type' => 'code',
                'redirect_uri' => Controller\Controller::getEnvironmentData('URL') . Controller\Controller::getEnvironmentData('BASE') . $f3->build('/sso/callbackAuthorization'),
                'client_id' => Controller\Controller::getEnvironmentData('CCP_SSO_CLIENT_ID'),
                'scope' => implode(' ', $scopes),
                'state' => $state
            ];

            if ($usePkce) {
                $urlParams['code_challenge']        = $pkceChallenge;
                $urlParams['code_challenge_method'] = 'S256';
            }

            $ssoAuthUrl = $f3->ssoClient()->getUrl();
            $ssoAuthUrl .= $f3->ssoClient()->getAuthorizationEndpointURI();
            $ssoAuthUrl .= '?' . http_build_query($urlParams, '', '&', PHP_QUERY_RFC3986 );

            $f3->status(302);
            $f3->reroute($ssoAuthUrl);
        }else{
            // SSO clientId missing
            $f3->set(self::SESSION_KEY_SSO_ERROR, self::ERROR_CCP_CLIENT_ID);
            self::getSSOLogger()->write(self::ERROR_CCP_CLIENT_ID);
            $f3->reroute([$rootAlias, ['*' => '']]);
        }
    }

    /**
     * callback handler for CCP SSO user Auth
     * -> see requestAuthorization()
     * @param \Base $f3
     * @throws \Exception
     */
    public function callbackAuthorization(\Base $f3) : void {
        $getParams = (array)$f3->get('GET');

        // users can log in either from @login (new user) or @map (existing user) root alias
        // -> or from /admin page
        // -> in case login fails, users should be redirected differently
        $rootAlias = 'login';
        if( !empty($f3->get(self::SESSION_KEY_SSO_FROM)) ){
            $rootAlias = $f3->get(self::SESSION_KEY_SSO_FROM);
        }

        $stateMap = (array)($f3->get(self::SESSION_KEY_SSO_STATE) ?: []);
        $stateMap = array_filter($stateMap, fn($v) => is_array($v) && isset($v['createdAt']));
        $incomingState = (string)($getParams['state'] ?? '');

        if(!empty($stateMap)){
            // check response and validate 'state'
            if(
                isset($getParams['code']) &&
                !empty($getParams['code']) &&
                !empty($incomingState) &&
                isset($stateMap[$incomingState])
            ){
                // consume the matched state entry (getAndDelete semantics)
                $entry = $stateMap[$incomingState];
                if(!empty($entry['from'])){
                    $rootAlias = $entry['from'];
                }
                $pkceVerifier = (string)($entry['pkceVerifier'] ?? '');
                unset($stateMap[$incomingState]);
                if(empty($stateMap)){
                    $f3->clear(self::SESSION_KEY_SSO_STATE);
                }else{
                    $f3->set(self::SESSION_KEY_SSO_STATE, $stateMap);
                }
                $f3->clear(self::SESSION_KEY_SSO_FROM);

                $accessData = $this->getSsoAccessData($getParams['code'], $pkceVerifier);

                if(isset($accessData->accessToken, $accessData->esiAccessTokenExpires, $accessData->refreshToken)){
                    // login succeeded -> get basic character data for current login

                    $verificationCharacterData = $this->verifyCharacterData($accessData->accessToken);

                    if( !empty($verificationCharacterData) ){

                        // check if login is restricted to a characterID

                        // verification available data. Data is needed for "ownerHash" check

                        // get character data from ESI
                        $characterData = $this->getCharacterData((int)$verificationCharacterData->characterId);

                        if( isset($characterData->character) ){
                            // add "ownerHash" and SSO tokens
                            $characterData->character['ownerHash']              = $verificationCharacterData->owner;
                            $characterData->character['esiAccessToken']         = $accessData->accessToken;
                            $characterData->character['esiAccessTokenExpires']  = $accessData->esiAccessTokenExpires;
                            $characterData->character['esiRefreshToken']        = $accessData->refreshToken;
                            $characterData->character['esiScopes']              = $verificationCharacterData->scp;

                            // add/update static character data
                            $characterModel = $this->updateCharacter($characterData);

                            if( !is_null($characterModel) ){
                                // refresh corp/alliance affiliation from ESI
                                $characterModel->updateAffiliation();

                                // check if character is authorized to log in
                                if( ($authStatus = $characterModel->isAuthorized()) === 'OK'){
                                    // character is authorized to log in
                                    // -> update character log (current location,...)
                                    $characterModel = $characterModel->updateLog();

                                    // connect character with current user
                                    if(is_null($user = $this->getUser())){
                                        // connect character with existing user (no changes)
                                        if(is_null($user = $characterModel->getUser())){
                                            // no user found (new character) -> create new user and connect to character
                                            /**
                                             * @var Pathfinder\UserModel $user
                                             */
                                            $user = Pathfinder\AbstractPathfinderModel::getNew('UserModel');
                                            $user->name = $characterModel->name;
                                            $user->save();
                                        }
                                    }

                                    /**
                                     * @var Pathfinder\UserCharacterModel $userCharactersModel
                                     */
                                    if( is_null($userCharactersModel = $characterModel->userCharacter) ){
                                        $userCharactersModel = $characterModel->rel('userCharacter');
                                        $userCharactersModel->characterId = $characterModel;
                                    }

                                    // user might have changed
                                    $userCharactersModel->userId = $user;
                                    $userCharactersModel->save();

                                    // get updated character model
                                    $characterModel = $userCharactersModel->getCharacter();

                                    // login by character
                                    if($this->loginByCharacter($characterModel)){
                                        // set "login" cookie
                                        $this->setLoginCookie($characterModel);

                                        // -> pass current character data to target page
                                        $this->setTempCharacterData($characterModel->_id);

                                        // route to "map"
                                        if($rootAlias == 'admin'){
                                            $f3->reroute([$rootAlias, ['*' => '']]);
                                        }else{
                                            $f3->reroute(['map', ['*' => '']]);
                                        }
                                    }else{
                                        $f3->set(self::SESSION_KEY_SSO_ERROR, sprintf(self::ERROR_LOGIN_FAILED, $characterModel->name));
                                    }
                                }else{
                                    // character is not authorized to log in
                                    $f3->set(self::SESSION_KEY_SSO_ERROR,
                                        sprintf(self::ERROR_CHARACTER_FORBIDDEN, $characterModel->name, Pathfinder\CharacterModel::AUTHORIZATION_STATUS[$authStatus])
                                    );
                                }
                            }
                        }else{
                            // failed to load characterData from API
                            $f3->set(self::SESSION_KEY_SSO_ERROR, self::ERROR_CHARACTER_DATA);
                        }
                    }else{
                        // failed to verify character by CCP SSO
                        $f3->set(self::SESSION_KEY_SSO_ERROR, self::ERROR_CHARACTER_VERIFICATION);
                    }
                }else{
                    // SSO "accessData" missing (e.g. timeout)
                    $f3->set(self::SESSION_KEY_SSO_ERROR, sprintf(self::ERROR_SERVICE_TIMEOUT, self::SSO_TIMEOUT));
                }
            }else{
                // invalid SSO response
                $f3->set(self::SESSION_KEY_SSO_ERROR, sprintf(self::ERROR_LOGIN_FAILED, 'Invalid response'));
            }
        }

        $f3->reroute([$rootAlias, ['*' => '']]);
    }

    /**
     * login by cookie name (character switch)
     * -> POST with "cookie" and the session CSRF "token"; anything else routes back to the login page
     * @param \Base $f3
     * @throws \Exception
     */
    public function login(\Base $f3) : void {
        // switch by cookie changes the logged in character -> POST with session token only (CSRF)
        if(!self::isValidCsrfPost($f3)){
            $f3->set(self::SESSION_KEY_SSO_ERROR, self::ERROR_COOKIE_LOGIN_TOKEN);
            $f3->reroute(['login']);
            return;
        }

        $cookieName = $f3->get('POST.cookie');
        $cookieName = is_string($cookieName) ? $cookieName : '';
        $character = null;

        if( !empty($cookieName) ){
            if( !empty($cookieData = $this->getCookieByName($cookieName) )){
                // cookie data is valid -> validate data against DB (security check!)
                if( !empty($characters = $this->getCookieCharacters(array_slice($cookieData, 0, 1, true))) ){
                    // character is valid and allowed to login
                    $character = $characters[$cookieName];
                }
            }
        }

        if(is_object($character)){
            // login by character
            if($this->loginByCharacter($character)){
                // route to "map"
                $f3->reroute(['map', ['*' => '']]);
            }else{
                $f3->set(self::SESSION_KEY_SSO_ERROR, sprintf(self::ERROR_LOGIN_FAILED, $character->name));
            }
        }else{
            $f3->set(self::SESSION_KEY_SSO_ERROR, self::ERROR_COOKIE_LOGIN);
        }

        // on error -> route back to login form
        $f3->reroute(['login']);
    }

    /**
     * get a valid "access_token" for oAuth 2.0 verification
     * @param string $authCode
     * @return null|\stdClass
     */
    protected function getSsoAccessData(string $authCode, string $pkceVerifier = '') : ?\stdClass {
        return $this->verifyAuthorizationCode($authCode, $pkceVerifier);
    }

    /**
     * verify authorization code, and get an "access_token" data
     * @param string $authCode
     * @return \stdClass
     */
    protected function verifyAuthorizationCode(string $authCode, string $pkceVerifier = '') : \stdClass {
        $requestParams = [
            'grant_type' => 'authorization_code',
            'code'       => $authCode,
        ];
        if (!empty($pkceVerifier)) {
            $requestParams['code_verifier'] = $pkceVerifier;
        }

        return $this->requestAccessData($requestParams);
    }

    /**
     * get new "access_token" by an existing "refresh_token"
     * -> if "access_token" is expired, this function gets a fresh one
     * @param string $refreshToken
     * @return \stdClass
     */
    public function refreshAccessToken(string $refreshToken) : \stdClass {
        $requestParams = [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken
        ];

        return $this->requestAccessData($requestParams);
    }

    /**
     * ask CCP SSO to revoke the character's "refresh_token" (logout)
     * -> best effort: short timeout, any failure is logged once and ignored
     * -> the stored (encrypted) token is kept, a new SSO login overwrites it
     * @param Pathfinder\CharacterModel $character
     */
    public function revokeRefreshToken(Pathfinder\CharacterModel $character) : void {
        try{
            $refreshToken = Lib\TokenCipher::decrypt((string)$character->get('esiRefreshToken'));
            if($refreshToken === ''){
                return;
            }

            [$clientId, $secretKey] = $this->getAuthorizationData();
            $ssoUrl = self::getEnvironmentData('CCP_SSO_URL');
            $client = new \GuzzleHttp\Client([
                'timeout'           => self::SSO_REVOKE_TIMEOUT,
                'connect_timeout'   => self::SSO_REVOKE_TIMEOUT
            ]);
            $client->post(rtrim(is_string($ssoUrl) ? $ssoUrl : '', '/') . '/v2/oauth/revoke', [
                'auth'          => [$clientId, $secretKey],
                'headers'       => ['User-Agent' => $this->getUserAgent()],
                'form_params'   => ['token_type_hint' => 'refresh_token', 'token' => $refreshToken]
            ]);
        }catch(\Throwable $e){
            // log no request data (token, credentials): status code or connection error only
            if($e instanceof \GuzzleHttp\Exception\RequestException && ($response = $e->getResponse())){
                $reason = 'HTTP ' . $response->getStatusCode();
            }elseif($e instanceof \GuzzleHttp\Exception\ConnectException){
                $reason = $e->getMessage();
            }else{
                $reason = $e::class;
            }
            self::getSSOLogger()->write(sprintf(self::ERROR_REVOKE_TOKEN, $character->_id, $reason));
        }
    }

    /**
     * request an "access_token" AND "refresh_token" data
     * -> this can either be done by sending a valid "authorization code"
     * OR by providing a valid "refresh_token"
     * @param array<string, mixed> $requestParams
     * @return \stdClass
     */
    protected function requestAccessData( $requestParams) : \stdClass {
        $accessData = (object) [];
        $accessData->accessToken = null;
        $accessData->refreshToken = null;
        $accessData->esiAccessTokenExpires = 0;

        $authCodeRequestData = $this->getF3()->ssoClient()->send('getAccess', $this->getAuthorizationData(), $requestParams);

        if( !empty($authCodeRequestData) ){
            if( !empty($authCodeRequestData['accessToken']) ){
                // accessToken is required for endpoints that require Auth
                $accessData->accessToken =  $authCodeRequestData['accessToken'];
            }

            if( !empty($authCodeRequestData['expiresIn']) ){
                // expire time for accessToken
                try{
                    $accessTokenExpires = $this->getF3()->get('getDateTime')();
                    $accessTokenExpires->add(new \DateInterval('PT' . (int)$authCodeRequestData['expiresIn'] . 'S'));

                    $accessData->esiAccessTokenExpires = $accessTokenExpires->format('Y-m-d H:i:s');
                }catch(\Throwable $e){
                    $this->getF3()->error(500, $e->getMessage(), $e->getTrace());
                }
            }

            if( !empty($authCodeRequestData['refreshToken']) ){
                // this token is used to refresh/get a new access_token when expires
                $accessData->refreshToken =  $authCodeRequestData['refreshToken'];
            }
        }else{
            $grantType = $requestParams['grant_type'] ?? 'unknown';
            self::getSSOLogger()->write(sprintf(self::ERROR_ACCESS_TOKEN . ' grant_type=[%s]',
                print_r(self::redactSecrets($requestParams), true),
                $grantType
            ));
        }

        return $accessData;
    }

    /**
     * redact sensitive keys from a parameter array before logging
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private static function redactSecrets(array $params) : array {
        foreach (['refresh_token', 'code', 'client_secret'] as $key) {
            if (isset($params[$key])) {
                $params[$key] = '[REDACTED]';
            }
        }
        return $params;
    }

    /**
     * verify character data by decoding JWT "access_token"
     * -> verify against CCP JWK
     * -> get some basic information (like character id)
     * @param string $accessToken
     * @return object|null null on any verification failure
     */
    public function verifyCharacterData(string $accessToken) : ?object {
        try {
            $characterData = $this->verifyJwtAccessToken($accessToken);
            $characterData->characterId = (int)explode(':', $characterData->sub)[2];
            /** @var \stdClass $characterData JWT::decode() returns a stdClass */
            // "scp" is a string for a single scope and missing for none
            $characterData->scp = (array)($characterData->scp ?? []);
            return $characterData;
        } catch (\Throwable $e) {
            self::getSSOLogger()->write(sprintf(self::ERROR_VERIFY_CHARACTER, $e->getMessage()));
            return null;
        }
    }

    /**
     * verify JWT by comparing to CCP public JWK
     * -> get Ccp JWKs
     * -> decode accessToken using JWKs
     * -> Verify token claim is correct
     * @param string $accessToken
     * @return object
     * @throws \UnexpectedValueException on issuer or audience mismatch
    */
    public function verifyJwtAccessToken(string $accessToken) : object {
        JWT::$leeway = 10;
        $ccpJwks = $this->getCcpJwkData();

        // parse JWKS; on structural failure assume cached blob is corrupt and refetch once
        try {
            $keySet = JWK::parseKeySet($ccpJwks);
        } catch (\UnexpectedValueException | \InvalidArgumentException $e) {
            $this->getF3()->clear(self::JWKS_CACHE_KEY);
            $ccpJwks = $this->getCcpJwkData();
            $keySet = JWK::parseKeySet($ccpJwks);
        }

        try {
            // firebase/php-jwt v6.4+: algs are embedded in Key objects returned by parseKeySet; no separate alg array needed
            $decodedJwt = JWT::decode($accessToken, $keySet);
        } catch (\UnexpectedValueException $e) {
            // "kid" invalid = CCP rotated keys while our JWKS was cached — bust cache and retry once
            if (str_contains($e->getMessage(), '"kid" invalid')) {
                $this->getF3()->clear(self::JWKS_CACHE_KEY);
                $ccpJwks = $this->getCcpJwkData();
                $decodedJwt = JWT::decode($accessToken, JWK::parseKeySet($ccpJwks));
            } else {
                throw $e;
            }
        }

        // F1: issuer must match configured claim (previous strpos !== true was always true — never actually blocked)
        if (!hash_equals(static::getSsoJwkClaim(), (string)$decodedJwt->iss)) {
            throw new \UnexpectedValueException('JWT issuer mismatch');
        }

        // F2: audience must include our client ID (firebase/php-jwt does not verify aud automatically)
        $expectedClientId = (string)Controller\Controller::getEnvironmentData('CCP_SSO_CLIENT_ID');
        $aud = $decodedJwt->aud ?? null;
        $audList = is_array($aud) ? $aud : (is_string($aud) ? [$aud] : []);
        if (!in_array($expectedClientId, $audList, true)) {
            throw new \UnexpectedValueException('JWT audience mismatch');
        }

        // azp (authorized party) must match client ID if present
        if (isset($decodedJwt->azp) && (string)$decodedJwt->azp !== $expectedClientId) {
            throw new \UnexpectedValueException('JWT authorized party mismatch');
        }

        return $decodedJwt;
    }

    /**
     * get JWK from CCP and return decoded json object
     * Results are cached in F3 for JWKS_CACHE_TTL seconds to avoid a round-trip on every login.
     * The cache entry carries an HMAC-SHA256 so a JWKS swapped in via cache (Redis) write access
     * is rejected and refetched. Without a usable key the cache is skipped.
     * @return array<string, mixed>
    */
    protected function getCcpJwkData() : array {
        $f3 = $this->getF3();
        $hmacKey = self::getJwksCacheHmacKey();

        if ($hmacKey !== null && ($cached = $f3->get(self::JWKS_CACHE_KEY))) {
            $json = is_array($cached) ? ($cached['json'] ?? null) : null;
            $mac = is_array($cached) ? ($cached['mac'] ?? null) : null;
            if (
                is_string($json) && is_string($mac) &&
                hash_equals(hash_hmac('sha256', $json, $hmacKey), $mac) &&
                is_array($jwks = json_decode($json, true))
            ) {
                return $jwks;
            }
            // missing/wrong HMAC or undecodable JSON (tampered, or written by older code) -> discard and refetch
            $f3->clear(self::JWKS_CACHE_KEY);
            self::getSSOLogger()->write(sprintf(self::WARNING_JWKS_CACHE_HMAC, __METHOD__));
        }

        $jwkJson = $f3->ssoClient()->send('getJWKS');

        if( !empty($jwkJson) ){
            // ensure items in 'keys' are arrays and not objects
            array_walk($jwkJson['keys'], function(&$item): void{$item = (array) $item;});
            if ($hmacKey !== null && ($json = json_encode($jwkJson)) !== false) {
                $f3->set(self::JWKS_CACHE_KEY, [
                    'json' => $json,
                    'mac'  => hash_hmac('sha256', $json, $hmacKey)
                ], self::JWKS_CACHE_TTL);
            }
            return $jwkJson;
        }

        self::getSSOLogger()->write(sprintf(self::ERROR_LOGIN_FAILED, __METHOD__));
        return [];
    }

    /**
     * get character data
     * @param int $characterId
     * @return \stdClass
     * @throws \Exception
     */
    public function getCharacterData(int $characterId) : \stdClass{
        $characterData = (object) [];

        if($characterId){
            $characterDataBasic = $this->getF3()->ccpClient()->send('getCharacter', $characterId);
            if( !empty($characterDataBasic) ){
                // remove some "unwanted" data -> not relevant for Pathfinder
                $characterData->character = array_filter($characterDataBasic, fn($key) => in_array($key, ['id', 'name', 'securityStatus']), ARRAY_FILTER_USE_KEY);

            }
        }

        return $characterData;
    }

    /**
     * update character
     * @param \stdClass $characterData
     * @return Pathfinder\CharacterModel|null
     * @throws \Exception
     */
    protected function updateCharacter(\stdClass $characterData) : ?Pathfinder\CharacterModel {
        $character = null;

        if(!empty($characterData->character)){
            /**
             * @var Pathfinder\CharacterModel $character
             */
            $character = Pathfinder\AbstractPathfinderModel::getNew('CharacterModel');
            $character->getById((int)$characterData->character['id'], 0);
            $character->copyfrom($characterData->character, [
                'id', 'name', 'ownerHash', 'esiAccessToken', 'esiAccessTokenExpires', 'esiRefreshToken', 'esiScopes', 'securityStatus'
            ]);

            $character->save();
        }

        return $character;
    }

    /**
     * get data for HTTP "Authorization:" Header
     * -> This header is required for any Auth-required endpoints!
     * @return array<int, string|mixed[]|null>
     */
    protected function getAuthorizationData() : array {
        return [
            Controller\Controller::getEnvironmentData('CCP_SSO_CLIENT_ID'),
            Controller\Controller::getEnvironmentData('CCP_SSO_SECRET_KEY'),
            'basic'
        ];
    }

    /**
     * get CCP SSO url from configuration file
     * -> throw error if url is broken/missing
     * @return string
     */
    static function getSsoUrlRoot() : string {
        $url = '';
        if( \Audit::instance()->url(self::getEnvironmentData('CCP_SSO_URL')) ){
            $url = self::getEnvironmentData('CCP_SSO_URL');
        }else{
            $error = sprintf(self::ERROR_CCP_SSO_URL, __METHOD__);
            self::getSSOLogger()->write($error);
            \Base::instance()->error(502, $error);
        }

        return $url;
    }

    /**
     * get CCP SSO JWK CLAIM from configuration file
     * -> throw error if string is missing
     * @return string
     */
    static function getSsoJwkClaim() : string {
        $str = self::getEnvironmentData('CCP_SSO_JWK_CLAIM');
        
        if( empty($str)){
            $error = sprintf(self::ERROR_CCP_JWK_CLAIM, __METHOD__);
            self::getSSOLogger()->write($error);
            \Base::instance()->error(502, $error);
        }

        return $str;
    }

    /**
     * HMAC sub-key for the JWKS cache entry, derived from TOKEN_ENCRYPTION_KEY with a fixed label
     * so the encryption key bytes are not reused directly. Null if the key is missing or malformed
     * (login fails closed in that case anyway, see TokenCipher).
     * @return string|null
     */
    protected static function getJwksCacheHmacKey() : ?string {
        try {
            return Lib\TokenCipher::deriveSubKey(self::JWKS_CACHE_HMAC_LABEL);
        } catch (\RuntimeException) {
            return null;
        }
    }

    /**
     * get logger for SSO logging
     * @return \Log
     */
    static function getSSOLogger() : \Log {
        return parent::getLogger('SSO');
    }
}
