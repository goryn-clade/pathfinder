<?php
/**
 * Created by PhpStorm.
 * User: exodus4d
 * Date: 11.04.15
 * Time: 15:20
 */

namespace Exodus4D\Pathfinder\Model\Pathfinder;

use Exodus4D\Pathfinder\Controller\Ccp\Sso as Sso;
use Exodus4D\Pathfinder\Controller\Api\User as User;
use Exodus4D\Pathfinder\Lib\Config;
use Exodus4D\Pathfinder\Lib\TokenCipher;
use Exodus4D\Pathfinder\Model\Universe;
use DB\SQL\Schema;

class CharacterModel extends AbstractPathfinderModel {

    /**
     * @var string
     */
    protected $table                    = 'character';

    /**
     * cache key prefix for getData(); result WITH log data
     */
    const DATA_CACHE_KEY_LOG            = 'LOG';

    /**
     * log message for character access
     */
    const LOG_ACCESS                    = 'charId: [%20s], status: %s, charName: %s';

    /**
     * max count of historic character logs
     * -> this includes logs where just e.g. shipTypeId has changed but no systemId change!
     */
    const MAX_LOG_HISTORY_DATA          = 10;

    /**
     * TTL for historic character logs
     */
    const TTL_LOG_HISTORY               = 60 * 60 * 22;

    /**
     * cache key prefix historic character logs
     */
    const DATA_CACHE_KEY_LOG_HISTORY    = 'LOG_HISTORY';

    /**
     * character authorization status
     * @var array<string, bool|string>
     */
    const AUTHORIZATION_STATUS = [
        'OK'            => true,                                        // success
        'UNKNOWN'       => 'error',                                     // general authorization error
        'CHARACTER'     => 'failed to match character allowlist',
        'CORPORATION'   => 'failed to match corporation allowlist',
        'ALLIANCE'      => 'failed to match alliance allowlist',
        'KICKED'        => 'character is kicked',
        'BANNED'        => 'character is banned'
    ];
    
    /**
     * enables change for "kicked" column
     * -> see kick();
     * @var bool
     */
    private $allowKickChange = false;

    /**
     * enables change for "banned" column
     * -> see ban();
     * @var bool
     */
    private $allowBanChange = false;

    /**
     * @var array<string, mixed>
     */
    protected $fieldConf = [
        'lastLogin' => [
            'type' => Schema::DT_TIMESTAMP,
            'index' => true
        ],
        'affiliationUpdated' => [
            'type' => Schema::DT_TIMESTAMP,
            'index' => true,
            'default' => null,
            'nullable' => true
        ],
        'active' => [
            'type' => Schema::DT_BOOL,
            'nullable' => false,
            'default' => 1,
            'index' => true
        ],
        'name' => [
            'type' => Schema::DT_VARCHAR128,
            'nullable' => false,
            'default' => ''
        ],
        'ownerHash' => [
            'type' => Schema::DT_VARCHAR128,
            'nullable' => false,
            'default' => ''
        ],
        'esiAccessToken' => [
            'type' => Schema::DT_TEXT
        ],
        'esiAccessTokenExpires' => [
            'type' => Schema::DT_TIMESTAMP,
            'default' => Schema::DF_CURRENT_TIMESTAMP,
            'index' => true
        ],
        'esiRefreshToken' => [
            'type' => Schema::DT_VARCHAR256
        ],
        'esiScopes' => [
            'type' => self::DT_JSON
        ],
        'corporationId' => [
            'type' => Schema::DT_INT,
            'index' => true,
            'belongs-to-one' => \Exodus4D\Pathfinder\Model\Pathfinder\CorporationModel::class,
            'constraint' => [
                [
                    'table' => 'corporation',
                    'on-delete' => 'SET NULL'
                ]
            ]
        ],
        'allianceId' => [
            'type' => Schema::DT_INT,
            'index' => true,
            'belongs-to-one' => \Exodus4D\Pathfinder\Model\Pathfinder\AllianceModel::class,
            'constraint' => [
                [
                    'table' => 'alliance',
                    'on-delete' => 'SET NULL'
                ]
            ]
        ],
        'roleId' => [
            'type' => Schema::DT_INT,
            'nullable' => false,
            'default' => 1,
            'index' => true,
            'belongs-to-one' => \Exodus4D\Pathfinder\Model\Pathfinder\RoleModel::class,
            'constraint' => [
                [
                    'table' => 'role',
                    'on-delete' => 'CASCADE'
                ]
            ],
        ],
        'cloneLocationId' => [
            'type' => Schema::DT_BIGINT,
            'index' => true,
            'activity-log' =>  true
        ],
        'cloneLocationType' => [
            'type' => Schema::DT_VARCHAR128,
            'nullable' => false,
            'default' => ''
        ],
        'kicked' => [
            'type' => Schema::DT_TIMESTAMP,
            'index' => true
        ],
        'banned' => [
            'type' => Schema::DT_TIMESTAMP,
            'index' => true
        ],
        'shared' => [
            'type' => Schema::DT_BOOL,
            'nullable' => false,
            'default' => 0
        ],
        'logLocation' => [
            'type' => Schema::DT_BOOL,
            'nullable' => false,
            'default' => 1
        ],
        'selectLocation' => [
            'type' => Schema::DT_BOOL,
            'nullable' => false,
            'default' => 0
        ],
        'securityStatus' => [
            'type' => Schema::DT_FLOAT,
            'nullable' => false,
            'default' => 0
        ],
        'userCharacter' => [
            'has-one' => [\Exodus4D\Pathfinder\Model\Pathfinder\UserCharacterModel::class, 'characterId']
        ],
        'characterLog' => [
            'has-one' => [\Exodus4D\Pathfinder\Model\Pathfinder\CharacterLogModel::class, 'characterId']
        ],
        'characterMaps' => [
            'has-many' => [\Exodus4D\Pathfinder\Model\Pathfinder\CharacterMapModel::class, 'characterId']
        ],
        'characterAuthentications' => [
            'has-many' => [\Exodus4D\Pathfinder\Model\Pathfinder\CharacterAuthenticationModel::class, 'characterId']
        ]
    ];

    /**
     * get character data
     * @param bool $addLogData
     * @param bool $addLogHistoryData
     * @return mixed|object|null
     * @throws \Exception
     */
    public function getData($addLogData = false, $addLogHistoryData = false){
        // check for cached data
        if(is_null($characterData = $this->getCacheData())){
            // no cached character data found

            $characterData                      = (object) [];
            $characterData->id                  = $this->_id;
            $characterData->name                = $this->name;
            $characterData->role                = $this->roleId->getData();
            $characterData->shared              = $this->shared;
            $characterData->logLocation         = $this->logLocation;
            $characterData->selectLocation      = $this->selectLocation;

            // check for corporation
            if($corporation = $this->getCorporation()){
                $characterData->corporation     = $corporation->getData();
            }

            // check for alliance
            if($alliance = $this->getAlliance()){
                $characterData->alliance        = $alliance->getData();
            }

            // max caching time for a system
            // cached date has to be cleared manually on any change
            // this applies to system, connection,... changes (+ all other dependencies)
            $this->updateCacheData($characterData);
        }

        if($addLogData){
            if(is_null($logData = $this->getCacheData(self::DATA_CACHE_KEY_LOG))){
                if($logModel = $this->getLog()){
                    $logData = $logModel->getData();
                    $this->updateCacheData($logData, self::DATA_CACHE_KEY_LOG);
                }
            }

            if($logData){
                $characterData->log             = $logData;
            }
        }

        if($addLogHistoryData && ($characterData->log ?? null)){
            $characterData->logHistory          = $this->getLogHistoryJumps($characterData->log->system->id);
        }

        // temp "authStatus" should not be cached
        if($this->authStatus){
            $characterData->authStatus          = $this->authStatus;
        }

        return $characterData;
    }

    /**
     * get "basic" character data
     * @return \stdClass
     * @throws \Exception
     */
    public function getBasicData() : \stdClass {
        $characterData = (object) [];
        $characterData->id = $this->_id;
        $characterData->name = $this->name;

        // check for corporation
        if($corporation = $this->getCorporation()){
            $characterData->corporation = $corporation->getData(false);
        }

        // check for alliance
        if($alliance = $this->getAlliance()){
            $characterData->alliance = $alliance->getData();
        }

        return $characterData;
    }

    /**
     * set corporation for this character
     * -> corp change resets admin actions (e.g. kick/ban)
     * @param CorporationModel|int $corporationId
     * @return mixed
     */
    public function set_corporationId(CorporationModel|int $corporationId){
        $currentCorporationId = (int)$this->get('corporationId', true);

        if($currentCorporationId !== $corporationId){
             $this->resetAdminColumns();
        }

        return $corporationId;
    }

    /**
     * set unique "ownerHash" for this character
     * -> Hash will change when  character is transferred (sold)
     * @param string $ownerHash
     * @return string
     */
    public function set_ownerHash($ownerHash){
        if( $this->ownerHash !== $ownerHash ){
            if( $this->hasUserCharacter() ){
                // reset admin actions (e.g. kick/ban)
                $this->resetAdminColumns();

                // new ownerHash -> new user (reset)
                $this->userCharacter->erase();
            }

            // delete all existing login-cookie data
            $this->logout();
        }

        return $ownerHash;
    }

    /**
     * setter for "kicked" until time
     * @param int|bool|null $minutes
     * @return mixed|null|string
     * @throws \Exception
     */
    public function set_kicked(int|bool|null $minutes){
        if($this->allowKickChange){
            // allowed to set/change -> reset "allowed" property
            $this->allowKickChange = false;
            $kicked = null;

            if($minutes){
                $seconds = $minutes * 60;
                $timezone = self::getF3()->get('getTimeZone')();
                $kickedUntil = new \DateTime('now', $timezone);

                // add cookie expire time
                $kickedUntil->add(new \DateInterval('PT' . $seconds . 'S'));
                $kicked = $kickedUntil->format('Y-m-d H:i:s');
            }
        }else{
            // not allowed to set/change -> keep current status
            $kicked = $this->kicked;
        }

        return $kicked;
    }

    /**
     * setter for "banned" status
     * @param bool|int $status
     * @return mixed|string|null
     * @throws \Exception
     */
    public function set_banned(bool|int $status){
        if($this->allowBanChange){
            // allowed to set/change -> reset "allowed" property
            $this->allowBanChange = false;
            $banned = null;

            if($status){
                $timezone = self::getF3()->get('getTimeZone')();
                $bannedSince = new \DateTime('now', $timezone);
                $banned = $bannedSince->format('Y-m-d H:i:s');
            }
        }else{
            // not allowed to set/change -> keep current status
            $banned = $this->banned;
        }

        return $banned;
    }

    /**
     * logLocation specifies whether the current system should be tracked or not
     * @param bool $logLocation
     * @return bool
     */
    public function set_logLocation(bool $logLocation){
        $logLocation = (bool)$logLocation;
        if(
            !$logLocation &&
            $logLocation !== $this->logLocation
        ){
            $this->deleteLog();
        }

        return $logLocation;
    }

    /**
     * Encrypt esiAccessToken at rest (F5).
     * Setter is invoked by Cortex on direct assignment and copyfrom(), so both
     * write paths (SSO callback + refresh) are covered transparently.
     */
    public function set_esiAccessToken(mixed $value): string {
        return TokenCipher::encrypt((string)$value);
    }

    /**
     * Encrypt esiRefreshToken at rest (F5). See set_esiAccessToken.
     */
    public function set_esiRefreshToken(mixed $value): string {
        return TokenCipher::encrypt((string)$value);
    }

    /**
     * kick character for $minutes
     * -> do NOT use $this->kicked!
     * -> this will not work (prevent abuse)
     * @param bool|int $minutes
     */
    public function kick($minutes = false): void{
        // enables "kicked" change for this model
        $this->allowKickChange = true;
        $this->kicked = $minutes;
    }

    /**
     * ban character
     * -> do NOT use $this->banned!
     * -> this will not work (prevent abuse)
     * @param bool|int $status
     */
    public function ban($status = false): void{
        // enables "banned" change for this model
        $this->allowBanChange = true;
        $this->banned = $status;
    }

    /**
     * Event "Hook" function
     * @param self $self
     * @param array<string, mixed> $pkeys
     */
    public function afterInsertEvent($self, $pkeys): void{
        $self->clearCacheData();
    }

    /**
     * Event "Hook" function
     * @param self $self
     * @param array<string, mixed> $pkeys
     */
    public function afterUpdateEvent($self, $pkeys): void{
        $self->clearCacheData();
    }

    /**
     * Event "Hook" function
     * @param self $self
     * @param array<string, mixed> $pkeys
     */
    public function afterEraseEvent($self, $pkeys): void{
        $self->clearCacheData();
    }

    /**
     * see parent
     */
    #[\Override]
    public function clearCacheData(): void{
        parent::clearCacheData();

        // clear data with "log" as well!
        parent::clearCacheDataWithPrefix(self::DATA_CACHE_KEY_LOG);
    }

    /**
     * resets some columns that could have changed by admins (e.g. kick/ban)
     */
    private function resetAdminColumns(): void{
        $this->kick();
        $this->ban();
    }

    /**
     * check whether this character has already a user assigned to it
     * @return bool
     */
    public function hasUserCharacter() : bool {
        return is_object($this->userCharacter);
    }

    /**
     * check whether this character has an active location log
     * @return bool
     */
    public function hasLog() : bool {
        return is_object($this->characterLog);
    }

    /**
     * check whether this character has a corporation
     * @return bool
     */
    public function hasCorporation() : bool {
        return is_object($this->corporationId);
    }

    /**
     * check whether this character has an alliance
     * @return bool
     */
    public function hasAlliance() : bool {
        return is_object($this->allianceId);
    }

    /**
     * @return UserModel|null
     */
    public function getUser() : ?UserModel {
        return $this->hasUserCharacter() ? $this->userCharacter->userId : null;
    }

    /**
     * get the corporation from character
     * @return CorporationModel|null
     */
    public function getCorporation() : ?CorporationModel {
        return $this->corporationId;
    }

    /**
     * get the model that gets access to a new map of this type
     * -> private: this character, corporation: its corporation, alliance: its alliance
     * -> null if the character has no corporation/alliance for that type (or the type is unknown)
     * @param int $mapTypeId
     * @return CharacterModel|CorporationModel|AllianceModel|null
     */
    public function getMapOwner(int $mapTypeId) : CharacterModel|CorporationModel|AllianceModel|null {
        return match($mapTypeId){
            2 => $this,
            3 => $this->getCorporation(),
            4 => $this->getAlliance(),
            default => null
        };
    }

    /**
     * get the ids of the accessible maps this character may delete or change the sharing of
     * -> see MapModel::isOwnedBy(). The client uses it to hide options (the server checks again on every request)
     * @return int[]
     */
    public function getOwnedMapIds() : array {
        $ownedMapIds = [];
        foreach($this->getMaps() as $map){
            if($map->isOwnedBy($this)){
                $ownedMapIds[] = (int)$map->_id;
            }
        }
        return $ownedMapIds;
    }

    /**
     * get the name of the character role (e.g. 'MEMBER', 'SUPER', 'CORPORATION')
     * @return string|null
     */
    public function getRoleName() : ?string {
        /** @var RoleModel|null $role */
        $role = $this->get('roleId', true) ? $this->roleId : null;
        return $role?->name;
    }

    /**
     * check if this (admin) character may kick or ban $character
     * -> SUPER admins: any other character
     * -> CORPORATION admins: other characters in their corporation without an admin role
     * @param CharacterModel $character
     * @return bool
     */
    public function canKickBan(CharacterModel $character) : bool {
        if((int)$character->_id === (int)$this->_id){
            return false;
        }
        switch($this->getRoleName()){
            case 'SUPER':
                return true;
            case 'CORPORATION':
                return !in_array($character->getRoleName(), ['SUPER', 'CORPORATION'], true) &&
                    $this->get('corporationId', true) &&
                    (int)$this->get('corporationId', true) === (int)$character->get('corporationId', true);
            default:
                return false;
        }
    }

    /**
     * check if character has a map right (e.g. 'map_update') for a map type
     * -> same rules as Util.hasRight() and MapUtil.checkRight() in JS
     * @param int    $mapTypeId
     * @param string $right
     * @return bool
     * @throws \Exception
     */
    public function hasMapRight(int $mapTypeId, string $right) : bool {
        $isSuper = $this->get('roleId', true) && $this->roleId->name === 'SUPER';
        switch($mapTypeId){
            case 2: // private
                return true;
            case 3: // corporation
                if(!$corporation = $this->getCorporation()){
                    return false;
                }
                if(!$corporationRight = $corporation->getRights([$right])[0] ?? null){
                    return false;
                }
                return $isSuper ||
                    $corporationRight->roleId->name === 'MEMBER' ||
                    (int)$corporationRight->get('roleId', true) === (int)$this->get('roleId', true);
            case 4: // alliance -> needs an alliance, only SUPER admins can delete
                if(!$this->hasAlliance()){
                    return false;
                }
                return $right !== 'map_delete' || $isSuper;
            default:
                return false;
        }
    }

    /**
     * get the alliance from character
     * @return AllianceModel|null
     */
    public function getAlliance() : ?AllianceModel {
        return $this->allianceId;
    }

    /**
     * get ESI API "access_token" from OAuth
     * @return bool|string
     */
    public function getAccessToken(){
        $accessToken = false;
        $refreshToken = true;

        // decrypt at-rest tokens once (F5). Empty/legacy/corrupt all surface as ''.
        // missing/malformed TOKEN_ENCRYPTION_KEY throws -> fail closed, character must re-authenticate
        try{
            $accessPlain  = TokenCipher::decrypt((string)$this->esiAccessToken);
            $refreshPlain = TokenCipher::decrypt((string)$this->esiRefreshToken);
        }catch(\RuntimeException $e){
            return false;
        }

        try{
            $timezone = self::getF3()->get('getTimeZone')();
            $now = new \DateTime('now', $timezone);

            if(
                !empty($accessPlain) &&
                !empty($this->esiAccessTokenExpires)
            ){
                $expireTime = \DateTime::createFromFormat(
                    'Y-m-d H:i:s',
                    $this->esiAccessTokenExpires,
                    $timezone
                );

                // check if token is not expired
                if($expireTime && $expireTime->getTimestamp() > $now->getTimestamp()){
                    // token still valid
                    $accessToken = $accessPlain;

                    // check if token should be renewed (close to expire)
                    $timeBuffer = 2 * 60;
                    $expireTime->sub(new \DateInterval('PT' . $timeBuffer . 'S'));

                    if($expireTime->getTimestamp() > $now->getTimestamp()){
                        // token NOT close to expire
                        $refreshToken = false;
                    }
                }
            }
        }catch(\Exception $e){
            self::getF3()->error(500, $e->getMessage(), $e->getTrace());
        }

        // no valid "accessToken" found OR
        // existing token is close to expire
        // -> get a fresh one by an existing "refreshToken"
        // -> in case request for new token fails (e.g. timeout) and old token is still valid -> keep old token
        if(
            $refreshToken &&
            !empty($refreshPlain)
        ){
            $ssoController = new Sso();
            $accessData =  $ssoController->refreshAccessToken($refreshPlain);

            if(isset($accessData->accessToken, $accessData->esiAccessTokenExpires, $accessData->refreshToken)){
                // setters encrypt before persistence
                $this->esiAccessToken = $accessData->accessToken;
                $this->esiAccessTokenExpires = $accessData->esiAccessTokenExpires;
                $this->esiRefreshToken = $accessData->refreshToken;
                $this->save();

                // return plaintext directly — $this->esiAccessToken is now ciphertext
                $accessToken = $accessData->accessToken;
            }
        }

        return $accessToken;
    }

    /**
     * check if character  is currently kicked
     * @return bool
     */
    public function isKicked() : bool {
        $kicked = false;
        if( !is_null($this->kicked) ){
            try{
                $kickedUntil = new \DateTime();
                $kickedUntil->setTimestamp( (int)strtotime($this->kicked) );
                $now = new \DateTime();
                $kicked = ($kickedUntil > $now);
            }catch(\Exception $e){
                self::getF3()->error(500, $e->getMessage(), $e->getTrace());
            }
        }

        return $kicked;
    }

    /**
     * checks whether this character is currently logged in
     * @return bool
     */
    public function checkLoginTimer() : bool {
        $loginCheck = false;

        if( !$this->dry() && $this->lastLogin ){
            // get max login time (minutes) from config
            $maxLoginMinutes = (int)Config::getPathfinderData('timer.logged');
            if($maxLoginMinutes){
                $timezone = self::getF3()->get('getTimeZone')();
                try{
                    $now = new \DateTime('now', $timezone);
                    $logoutTime = new \DateTime($this->lastLogin, $timezone);
                    $logoutTime->add(new \DateInterval('PT' . $maxLoginMinutes . 'M'));
                    if($logoutTime->getTimestamp() > $now->getTimestamp()){
                        $loginCheck = true;
                    }
                }catch(\Exception $e){
                    self::getF3()->error(500, $e->getMessage(), $e->getTrace());
                }
            }else{
                // no "max login" timer configured -> character still logged in
                $loginCheck = true;
            }
        }

        return $loginCheck;
    }

    /**
     * checks whether this character is authorized to log in
     * -> check corp/ally allowlist config (pathfinder.ini)
     * @return string
     */
    public function isAuthorized() : string {
        $authStatus = 'UNKNOWN';

        // check whether character is banned or temp kicked
        if(is_null($this->banned)){
            if( !$this->isKicked() ){
                $allowlistCharacter = array_filter( array_map(trim(...), (array)Config::getPathfinderData('login.character') ) );
                $allowlistCorporations = array_filter( array_map(trim(...), (array)Config::getPathfinderData('login.corporation') ) );
                $allowlistAlliance = array_filter( array_map(trim(...), (array)Config::getPathfinderData('login.alliance') ) );

                if(
                    empty($allowlistCharacter) &&
                    empty($allowlistCorporations) &&
                    empty($allowlistAlliance)
                ){
                    // no corp/ally restrictions set -> any character is allowed to login
                    $authStatus = 'OK';
                }elseif(
                    // check if session_sharing is enabled and if a character is saved in session
                    Config::getPathfinderData('login.session_sharing') === 1 &&
                    is_array($this->getF3()->get(User::SESSION_KEY_CHARACTERS))
                ){
                    // authorized character is already logged in -> any subsequent character is allowed to login
                    $authStatus = 'OK';
                }else{
                    // check if character is set in allowlist
                    if(
                        !empty($allowlistCharacter) &&
                        in_array((int)$this->_id, $allowlistCharacter)
                    ){
                        $authStatus =  'OK';
                    }else{
                        $authStatus = 'CHARACTER';
                    }

                    // check if character corporation is set in allowlist
                    if(
                        $authStatus != 'OK' &&
                        !empty($allowlistCorporations) &&
                        $this->hasCorporation()
                    ){
                        if( in_array((int)$this->get('corporationId', true), $allowlistCorporations) ){
                            $authStatus = 'OK';
                        }else{
                            $authStatus = 'CORPORATION';
                        }
                    }

                    // check if character alliance is set in allowlist
                    if(
                        $authStatus != 'OK' &&
                        !empty($allowlistAlliance) &&
                        $this->hasAlliance()
                    ){
                        if( in_array((int)$this->get('allianceId', true), $allowlistAlliance) ){
                            $authStatus =  'OK';
                        }else{
                            $authStatus = 'ALLIANCE';
                        }
                    }
                }
            }else{
                $authStatus = 'KICKED';
            }
        }else{
            $authStatus = 'BANNED';
        }

        return $authStatus;
    }

    /**
     * get Pathfinder role for character
     * @return RoleModel
     * @throws \Exception
     */
    protected function getRole() : RoleModel {
        $role = null;

        // check config files for hardcoded character roles
        if(self::getF3()->exists('PATHFINDER.ROLES.CHARACTER', $globalAdminData)){
            foreach((array)$globalAdminData as $adminData){
                if($adminData['ID'] === $this->_id){
                    switch($adminData['ROLE']){
                        case 'SUPER':
                            $role = RoleModel::getAdminRole();
                            break;
                        case 'CORPORATION':
                            $role = RoleModel::getCorporationManagerRole();
                            break;
                    }
                    break;
                }
            }
        }

        // check in-game roles
        if(
            is_null($role) &&
            !empty($rolesData = $this->requestRoles()) &&
            !empty($roles = $rolesData['roles'])
        ){
            // roles that grant admin access for this character
            $adminRoles = array_intersect(CorporationModel::ADMIN_ROLES, $roles);
            if(!empty($adminRoles)){
                $role = RoleModel::getCorporationManagerRole();
            }
        }

        // default role
        if(is_null($role)){
            $role = RoleModel::getDefaultRole();
        }

        return $role;
    }

    /**
     * get all character roles grouped by 'role type'
     * -> 'role types' are 'roles', 'rolesAtBase', 'rolesAtHq', 'rolesAtOther'
     * @return array<string, mixed>
     */
    protected function requestRoles() : array {
        $rolesData = [];
        $response = self::getF3()->ccpClient()->send('getCharacterRoles', $this->_id, $this->getAccessToken());
        if(!empty($response) && !isset($response['error'])){
            $rolesData = $response;
        }
        return $rolesData;
    }

    /**
     * check whether this char has accepted all "basic" api scopes
     * @return bool
     */
    public function hasBasicScopes() : bool {
        return empty(array_diff(Sso::getScopesByAuthType(), (array)$this->esiScopes));
    }

    /**
     * check whether this char has accepted all admin api scopes
     * @return bool
     */
    public function hasAdminScopes() : bool {
        return empty(array_diff(Sso::getScopesByAuthType('admin'), (array)$this->esiScopes));
    }

    /**
     * update clone data
     */
    public function updateCloneData(): void{
        if($accessToken = $this->getAccessToken()){
            $clonesData = self::getF3()->ccpClient()->send('getCharacterClones', $this->_id, $accessToken);
            if(!isset($clonesData['error'])){
                if(!empty($homeLocationData = $clonesData['home']['location'] ?? null)){
                    // clone home location data
                    $this->cloneLocationId = (int)$homeLocationData['id'];
                    $this->cloneLocationType = (string)$homeLocationData['type'];
                }
            }
        }
    }

    /**
     * @throws \Exception
     */
    public function updateRoleData(): void{
        $this->roleId = $this->getRole();
    }

    /**
     * get online status data from ESI
     * @param string $accessToken
     * @return array<string, mixed>
     */
    protected function getOnlineData(string $accessToken) : array {
        return self::getF3()->ccpClient()->send('getCharacterOnline', $this->_id, $accessToken);
    }

    /**
     * check online state from ESI
     * @param string $accessToken
     * @return bool
     */
    public function isOnline(string $accessToken) : bool {
        $isOnline = false;
        $onlineData = $this->getOnlineData($accessToken);

        if(($onlineData['online'] ?? false) === true){
            $isOnline = true;
        }

        return $isOnline;
    }

    /**
     * update character log (active system, ...)
     * -> API request for character log data
     * @param  $additionalOptions (optional) request options for cURL request
     * @return CharacterModel
     * @throws \Exception
     */
    public function updateLog( array $additionalOptions = []) : self {
        $deleteLog = false;
        $invalidResponse = false;

        //check if log update is enabled for this character
        // check if character has accepted all scopes. (This fkt is called by cron as well)
        if(
            $this->logLocation &&
            $this->hasBasicScopes()
        ){
            // Try to pull data from API
            if($accessToken = $this->getAccessToken()){
                if($this->isOnline($accessToken)){
                    $locationData = self::getF3()->ccpClient()->send('getCharacterLocation', $this->_id, $accessToken);

                    if(!empty($locationData['system']['id'])){
                        // character is currently in-game

                        // get current $characterLog or get new -------------------------------------------------------
                        if(!$characterLog = $this->getLog()){
                            // create new log
                            // -> new model: rel() is a shared (Registry) instance that may still hold another character's log (cron)
                            $characterLog = self::getNew('CharacterLogModel');
                        }

                        // get current log data and modify on change
                        $logData = $characterLog::toArray($characterLog->getData());

                        // check system and station data for changes --------------------------------------------------

                        // IDs for "systemId", "stationId" that require more data
                        $lookupUniverseIds = [];
                        if(
                            empty($logData['system']['name']) ||
                            $logData['system']['id'] !== $locationData['system']['id']
                        ){
                            // system changed -> request "system name" for current system
                            $lookupUniverseIds[] = $locationData['system']['id'];
                        }

                        $logData = array_replace_recursive($logData, $locationData);

                        // get "more" data for systemId ---------------------------------------------------------------
                        if(!empty($lookupUniverseIds)){
                            // get "more" information for some Ids (e.g. name)
                            $universeData = self::getF3()->ccpClient()->send('getUniverseNames', $lookupUniverseIds);

                            if(!empty($universeData) && !isset($universeData['error'])){
                                // We expect max ONE system AND/OR station data, not an array of e.g. systems
                                if(!empty($universeData['system'])){
                                    $universeData['system'] = reset($universeData['system']);
                                }

                                $logData = array_replace_recursive($logData, $universeData);
                            }else{
                                // this is important! universe data is a MUST HAVE!
                                $deleteLog = true;
                            }
                        }

                        // check station data for changes -------------------------------------------------------------
                        if(!$deleteLog){
                            // IDs for "stationId" that require more data
                            $lookupStationId = 0;
                            if(!empty($locationData['station']['id'])){
                                if(
                                    empty($logData['station']['name']) ||
                                    $logData['station']['id']  !== $locationData['station']['id']
                                ){
                                    // station changed -> request station data
                                    $lookupStationId = $locationData['station']['id'];
                                }
                            }else{
                                unset($logData['station']);
                            }

                            // get "more" data for stationId
                            if($lookupStationId > 0){
                                /**
                                 * @var Universe\StationModel $stationModel
                                 */
                                $stationModel = Universe\AbstractUniverseModel::getNew('StationModel');
                                $stationModel->loadById($lookupStationId, $accessToken, $additionalOptions);
                                if($stationModel->valid()){
                                    $stationData['station'] = $stationModel::toArray($stationModel->getData());
                                    $logData = array_replace_recursive($logData, $stationData);
                                }else{
                                    unset($logData['station']);
                                }
                            }
                        }

                        // check structure data for changes -----------------------------------------------------------
                        if(!$deleteLog){
                            // IDs for "structureId" that require more data
                            $lookupStructureId = 0;
                            if(!empty($locationData['structure']['id'])){
                                if(
                                    empty($logData['structure']['name']) ||
                                    $logData['structure']['id']  !== $locationData['structure']['id']
                                ){
                                    // structure changed -> request structure data
                                    $lookupStructureId = $locationData['structure']['id'];
                                }
                            }else{
                                unset($logData['structure']);
                            }

                            // get "more" data for structureId
                            if($lookupStructureId > 0){
                                /**
                                 * @var Universe\StructureModel $structureModel
                                 */
                                $structureModel = Universe\AbstractUniverseModel::getNew('StructureModel');
                                $structureModel->loadById($lookupStructureId, $accessToken, $additionalOptions);
                                if($structureModel->valid()){
                                    $structureData['structure'] = $structureModel::toArray($structureModel->getData());
                                    $logData = array_replace_recursive($logData, $structureData);
                                }else{
                                    unset($logData['structure']);
                                }
                            }
                        }

                        // check ship data for changes ----------------------------------------------------------------
                        if(!$deleteLog){
                            $shipData = self::getF3()->ccpClient()->send('getCharacterShip', $this->_id, $accessToken);

                            // IDs for "shipTypeId" that require more data
                            $lookupShipTypeId = 0;
                            if(!empty($shipData['ship']['typeId'])){
                                if(
                                    empty($logData['ship']['typeName']) ||
                                    $logData['ship']['typeId'] !== $shipData['ship']['typeId']
                                ){
                                    // ship changed -> request "station name" for current station
                                    $lookupShipTypeId = $shipData['ship']['typeId'];
                                }

                                // "shipName"/"shipId" could have changed...
                                $logData = array_replace_recursive($logData, $shipData);
                            }else{
                                // ship data should never be empty -> keep current one
                                //unset($logData['ship']);
                                $invalidResponse = true;
                            }

                            // get "more" data for shipTypeId
                            if($lookupShipTypeId > 0){
                                /**
                                 * @var Universe\TypeModel $typeModel
                                 */
                                $typeModel = Universe\AbstractUniverseModel::getNew('TypeModel');
                                $typeModel->loadById($lookupShipTypeId, '', $additionalOptions);
                                if(!$typeModel->dry()){
                                    $shipData['ship'] = (array)$typeModel->getShipData();
                                    $logData = array_replace_recursive($logData, $shipData);
                                }else{
                                    // this is important! ship data is a MUST HAVE!
                                    $deleteLog = true;
                                }
                            }
                        }

                        if(!$deleteLog){
                            // mark log as "updated" even if no changes were made
                            if(($additionalOptions['markUpdated'] ?? false) === true){
                                $characterLog->touch('updated');
                            }

                            $characterLog->setData($logData);
                            $characterLog->characterId = $this->_id;
                            $characterLog->save();

                            $this->characterLog = $characterLog;
                        }
                    }else{
                        // systemId should always exists
                        $invalidResponse = true;
                    }
                }else{
                    // user is in-game offline
                    $deleteLog = true;
                }
            }else{
                // access token request failed
                $deleteLog = true;
            }
        }else{
            // character deactivated location logging
            $deleteLog = true;
        }

        if($deleteLog){
            $this->deleteLog();
        }

        return $this;
    }

    /**
     * get 'character log' history data. Filter all data that does not represent a 'jump' (systemId change)
     * -> e.g. If just 'shipTypeId' has changed, this entry is filtered
     * @param int $systemIdPrev
     * @return array<string, mixed>
     */
    protected function getLogHistoryJumps(int $systemIdPrev =  0) : array {
        return $this->filterLogsHistory(function(array $historyEntry) use (&$systemIdPrev) : bool {
            $addEntry = false;
            if(
                !empty($historySystemId = (int)$historyEntry['log']['system']['id']) &&
                $historySystemId !== $systemIdPrev
            ){
                $addEntry = true;
                $systemIdPrev = $historySystemId;
            }

            return $addEntry;
        });
    }

    /**
     * filter 'character log' history data by $callback
     * -> reindex array keys! Otherwise json_encode() on result would return object!
     * @param \Closure $callback
     * @return array<string, mixed>
     */
    protected function filterLogsHistory(\Closure $callback) : array {
        return array_values(array_filter($this->getLogsHistory() , $callback));
    }

    /**
     * @return array<string, mixed>
     */
    public function getLogsHistory() : array {
        if(!is_array($logHistoryData = $this->getCacheData(self::DATA_CACHE_KEY_LOG_HISTORY))){
            $logHistoryData = [];
        }
        return $logHistoryData;
    }

    /**
     * add new 'character log' history entry
     * @param CharacterLogModel $characterLog
     * @param string $action
     */
    public function updateLogsHistory(CharacterLogModel $characterLog, string $action = 'update') : void {
        if(
            $this->valid() &&
            $this->_id === $characterLog->get('characterId', true)
        ){
            $task = 'add';
            $mapIds = [];
            $historyLog = $characterLog::toArray($characterLog->getData());

            if($logHistoryData = $this->getLogsHistory()){
                // skip logging if no relevant fields changed
                [$historyEntryPrev] = $logHistoryData;
                if($historyLogPrev = $historyEntryPrev['log']){
                    if(
                        ($historyLog['system']['id'] ?? null)        === ($historyLogPrev['system']['id'] ?? null) &&
                        ($historyLog['ship']['typeId'] ?? null)     === ($historyLogPrev['ship']['typeId'] ?? null) &&
                        ($historyLog['station']['id'] ?? null)      === ($historyLogPrev['station']['id'] ?? null) &&
                        ($historyLog['structure']['id'] ?? null)    === ($historyLogPrev['structure']['id'] ?? null)
                    ){
                        // no changes in 'relevant' fields -> just update timestamp
                        $task = 'update';
                        $mapIds = (array)$historyEntryPrev['mapIds'];
                    }
                }
            }

            $historyEntry = [
                'stamp'     => strtotime($characterLog->updated),
                'action'    => $action,
                'mapIds'    => $mapIds,
                'log'       => $historyLog
            ];

            if($task == 'update'){
                $logHistoryData[0] = $historyEntry;
            }else{
                array_unshift($logHistoryData, $historyEntry);

                // limit max history data
                array_splice($logHistoryData, self::MAX_LOG_HISTORY_DATA);
            }

            $this->updateCacheData($logHistoryData, self::DATA_CACHE_KEY_LOG_HISTORY, self::TTL_LOG_HISTORY);
        }
    }

    /**
     * try to update existing 'character log' history entry (replace data)
     * -> matched by 'stamp' timestamp
     * @param  $historyEntry
     * @return bool
     */
    protected function updateLogHistoryEntry( array $historyEntry) : bool {
        $updated = false;

        if(
            $this->valid() &&
            ($logHistoryData = $this->getLogsHistory())
        ){
            $map = function(array $entry) use ($historyEntry, &$updated) : array {
                if($entry['stamp'] === $historyEntry['stamp']){
                    $updated = true;
                    $entry = $historyEntry;
                }
                return $entry;
            };

            $logHistoryData = array_map($map, $logHistoryData);

            if($updated){
                $this->updateCacheData($logHistoryData, self::DATA_CACHE_KEY_LOG_HISTORY, self::TTL_LOG_HISTORY);
            }
        }

        return $updated;
    }

    /**
     * broadcast characterData
     */
    public function broadcastCharacterUpdate(): void{
        $characterData = $this->getData(true);

        self::getF3()->webSocket()->write('characterUpdate', $characterData);
    }

    /**
     * update character data from CCPs ESI API
     * @return array<int, string> (some status messages)
     * @throws \Exception
     */
    public function updateFromESI() : array {
        $status = [];

        if( $accessToken = $this->getAccessToken() ){
            // et basic character data
            // -> this is required for "ownerHash" hash check (e.g. character was sold,..)
            // -> the "id" check is just for security and should NEVER fail!
            $ssoController = new Sso();
            if(
                !empty( $verificationCharacterData = $ssoController->verifyCharacterData($accessToken) ) &&
                $verificationCharacterData->characterId === $this->_id
            ){
                // get character data from API
                $characterData = $ssoController->getCharacterData($this->_id);
                if( !empty($characterData->character) ){
                    $characterData->character['ownerHash'] = $verificationCharacterData->owner;
                    $characterData->character['esiScopes'] = $verificationCharacterData->scp;

                    $this->copyfrom($characterData->character, ['ownerHash', 'esiScopes', 'securityStatus']);
                    $this->save();
                }
            }else{
                $status[] = sprintf(Sso::ERROR_VERIFY_CHARACTER, $this->name);
            }
        }else{
            $status[] = sprintf(Sso::ERROR_ACCESS_TOKEN, $this->name);
        }

        return $status;
    }

    /**
     * Refresh corporation and alliance affiliation from ESI.
     * Skips if affiliationUpdated is less than 1 hour old.
     * Does not block login on ESI failure — returns false but lets caller proceed.
     * @return bool
     */
    public function updateAffiliation() : bool {
        if($this->affiliationUpdated){
            $timezone = self::getF3()->get('getTimeZone')();
            try{
                $lastUpdate = new \DateTime($this->affiliationUpdated, $timezone);
                $now = new \DateTime('now', $timezone);
                if(($now->getTimestamp() - $lastUpdate->getTimestamp()) < 3600){
                    return true;
                }
            }catch(\Exception){
                // fall through and refresh
            }
        }

        $affiliationData = self::getF3()->ccpClient()->send('getCharactersAffiliation', [$this->_id]);

        if(empty($affiliationData) || count($affiliationData) !== 1){
            Sso::getSSOLogger()->write(sprintf('updateAffiliation failed for character %d: empty or unexpected ESI response', $this->_id));
            return false;
        }

        $newCorpId = (int)($affiliationData[0]['corporation']['id'] ?? 0);
        $newAllianceId = (int)($affiliationData[0]['alliance']['id'] ?? 0);

        if(!$newCorpId){
            Sso::getSSOLogger()->write(sprintf('updateAffiliation failed for character %d: missing corporation_id in ESI response', $this->_id));
            return false;
        }

        /** @var CorporationModel $corporation */
        $corporation = self::getNew('CorporationModel');
        $corporation->getById($newCorpId, 0);
        if(!$corporation->valid()){
            Sso::getSSOLogger()->write(sprintf('updateAffiliation failed for character %d: could not load corporation %d', $this->_id, $newCorpId));
            return false;
        }

        $alliance = null;
        if($newAllianceId){
            /** @var AllianceModel $allianceModel */
            $allianceModel = self::getNew('AllianceModel');
            $allianceModel->getById($newAllianceId, 0);
            if($allianceModel->valid()){
                $alliance = $allianceModel;
            }
        }

        $timezone = self::getF3()->get('getTimeZone')();
        $this->corporationId = $corporation;
        $this->allianceId = $alliance;
        $this->affiliationUpdated = (new \DateTime('now', $timezone))->format('Y-m-d H:i:s');

        if(!$this->save()){
            Sso::getSSOLogger()->write(sprintf('updateAffiliation failed for character %d: save() returned false', $this->_id));
            return false;
        }

        return true;
    }

    /**
     * get a unique cookie name for this character
     * -> cookie name does not have to be "secure"
     * -> but is should be unique
     * @return string
     */
    public function getCookieName() : string {
        return md5($this->name);
    }

    /**
     * get the character log entry for this character
     * @return CharacterLogModel|null
     */
    public function getLog() : ?CharacterLogModel {
        return ($this->hasLog() && !$this->characterLog->dry()) ? $this->characterLog : null;
    }

    /**
     * get the first matched (most recent) log entry before $systemId.
     * -> The returned log entry *might* be previous system for this character
     * @param int $mapId
     * @param int $systemId
     * @return CharacterLogModel|null
     */
    public function getLogPrevSystem(int $mapId, int $systemId) : ?CharacterLogModel {
        $characterLog = null;

        if($mapId && $systemId){
            $skipRest = false;
            $logHistoryData = $this->filterLogsHistory(function(array $historyEntry) use ($mapId, $systemId, &$skipRest) : bool {
                $addEntry = false;
                //if(in_array($mapId, (array)$historyEntry['mapIds'], true)){   // $historyEntry is checked by EACH map -> would auto add system on map switch! #827
                if(!empty((array)$historyEntry['mapIds'])){                     // if $historyEntry was already checked by ANY other map -> no further checks
                    $skipRest = true;
                }

                if(
                    !$skipRest &&
                    !empty($historySystemId = (int)$historyEntry['log']['system']['id']) &&
                    $historySystemId !== $systemId
                ){
                    $addEntry = true;
                    $skipRest = true;
                }

                return $addEntry;
            });

            if(
                !empty($historyEntry = reset($logHistoryData)) &&
                is_array($historyEntry['mapIds'])
            ){
                /**
                 * @var CharacterLogModel $characterLog
                 */
                $characterLog = self::getNew('CharacterLogModel');
                $characterLog->setData($historyEntry['log']);

                // mark $historyEntry data as "checked" for $mapId
                array_push($historyEntry['mapIds'], $mapId);

                $this->updateLogHistoryEntry($historyEntry);
            }
        }

        return $characterLog;
    }

    /**
     * get mapModel by id and check if user has access
     * @param $mapId
     * @return MapModel|null
     * @throws \Exception
     */
    public function getMap(int $mapId) : ?MapModel {
        /**
         * @var MapModel $map
         */
        $map = self::getNew('MapModel');
        $map->getById($mapId);

        return $map->hasAccess($this) ? $map : null;
    }

    /**
     * get all accessible map models for this character
     * @return MapModel[]
     */
    public function getMaps() : array {
        if(Config::getPathfinderData('login.session_sharing') === 1){
            $maps = $this->getSessionCharacterMaps();
        }else{
            $maps = [];

            if($alliance = $this->getAlliance()){
                $maps = array_merge($maps, $alliance->getMaps());
            }

            if($corporation = $this->getCorporation()){
                $maps = array_merge($maps,  $corporation->getMaps());
            }

            $maps = array_merge($maps, $this->getPrivateMaps());
        }

        return $maps;
    }

    /**
     * get active private maps of this character, limited to 'max_count'
     * @return MapModel[]
     */
    public function getPrivateMaps() : array {
        $maps = [];

        if(is_object($this->characterMaps)){
            foreach($this->characterMaps as $characterMap){
                if(count($maps) >= Config::getMapsDefaultConfig('private')['max_count']){
                    break;
                }
                if($characterMap->mapId->isActive()){
                    $maps[] = $characterMap->mapId;
                }
            }
        }

        return $maps;
    }

    /**
     * get number of maps of a map type this character can still create,
     * before the owner (character, corporation, alliance) reaches 'max_count'
     * -> counts maps the same way getMaps() lists them
     * @param string $mapTypeName 'private', 'corporation' or 'alliance'
     * @return int
     */
    public function getFreeMapSlots(string $mapTypeName) : int {
        switch($mapTypeName){
            case 'private':
                $maps = $this->getPrivateMaps();
                break;
            case 'corporation':
                $maps = ($corporation = $this->getCorporation()) ? $corporation->getMaps() : [];
                break;
            case 'alliance':
                $maps = ($alliance = $this->getAlliance()) ? $alliance->getMaps() : [];
                break;
            default:
                return 0;
        }

        return max(0, (int)Config::getMapsDefaultConfig($mapTypeName)['max_count'] - count($maps));
    }

    /** 
     * get all accessible map models for all characters in session
     * using mapIds and characters index arrays to track what has already been processed
     * @return MapModel[]
     */
    public function getSessionCharacterMaps() : array {
        $maps = ["maps" => [], "mapIds" => []];
        
        // get all characters in session and iterate over them
        /**
         * @var CharacterModel $character
         */
        foreach(static::getAll(array_column($this->getF3()->get(User::SESSION_KEY_CHARACTERS), 'ID')) as $character){            
            if($alliance = $character->getAlliance()){
                foreach($alliance->getMaps() as $map){
                    if(!in_array($map->_id, $maps["mapIds"])){
                        array_push($maps["maps"], $map);
                        array_push($maps["mapIds"], $map->id);
                    }
                }
            }

            if($corporation = $character->getCorporation()){
                foreach($corporation->getMaps() as $map){
                    if(!in_array($map->_id, $maps["mapIds"])){
                        array_push($maps["maps"], $map);
                        array_push($maps["mapIds"], $map->id);
                    }
                }
            }

            foreach($character->getPrivateMaps() as $map){
                array_push($maps["maps"], $map);
            }
        }

        return $maps["maps"];
    }

    /**
     * delete current location
     */
    protected function deleteLog(): void {
        if($characterLog = $this->getLog()){
            $characterLog->erase();
        }
    }

    /**
     * delete authentications data
     */
    protected function deleteAuthentications(): void {
        if(is_object($this->characterAuthentications)){
            foreach($this->characterAuthentications as $characterAuthentication){
                /**
                 * @var CharacterAuthenticationModel $characterAuthentication
                 */
                $characterAuthentication->erase();
            }
        }
    }
    /**
     * character logout
     * @param bool $deleteLog
     * @param bool $deleteSession
     * @param bool $deleteCookie
     */
    public function logout(bool $deleteSession = true, bool $deleteLog = true, bool $deleteCookie = false): void{
        // delete current session data --------------------------------------------------------------------------------
        if($deleteSession){
            $sessionCharacterData = (array)$this->getF3()->get(User::SESSION_KEY_CHARACTERS);
            $sessionCharacterData = array_filter($sessionCharacterData, fn($data) => $data['ID'] != $this->_id);

            if(empty($sessionCharacterData)){
                // no active characters logged in -> destroy session entirely
                // (session_unset + session_destroy + clear PHPSESSID cookie)
                $this->getF3()->clear('SESSION');
            }else{
                // update remaining active characters
                $this->getF3()->set(User::SESSION_KEY_CHARACTERS, $sessionCharacterData);
            }
        }

        // delete current location data -------------------------------------------------------------------------------
        if($deleteLog){
            $this->deleteLog();
        }

        // delete auth cookie data ------------------------------------------------------------------------------------
        if($deleteCookie){
            $this->deleteAuthentications();
        }
    }

    /**
     * @see parent
     */
    public function filterRel() : void {
        $this->filter('userCharacter', self::getFilter('active', true));
        $this->filter('corporationId', self::getFilter('active', true));
        $this->filter('allianceId', self::getFilter('active', true));
        $this->filter('characterMaps', self::getFilter('active', true), ['order' => 'created']);
    }

    /**
     * merges two multidimensional characterSession arrays by checking characterID
     * @param  $characterDataBase
     * @return array<string, mixed>
     */
    public static function mergeSessionCharacterData( array $characterDataBase = []) : array {
        $addData = [];
        // get current session characters to be merged with
        $characterData = (array)self::getF3()->get(User::SESSION_KEY_CHARACTERS);

        foreach($characterDataBase as $i => $baseData){
            foreach($characterData as $data){
                if((int)$baseData['ID'] === (int)$data['ID']){
                    // overwrite static data -> should NEVER change on merge!
                    $characterDataBase[$i]['NAME'] = $data['NAME'];
                    $characterDataBase[$i]['TIME'] = $data['TIME'];
                }else{
                    $addData[] = $data;
                }
            }
        }

        return array_merge($characterDataBase, $addData);
    }

    /**
     * get all characters
     * @param  $characterIds
     * @return \DB\CortexCollection
     */
    public static function getAll( array $characterIds = []){
        $query = [
            'active = :active AND id IN :characterIds',
            ':active' => 1,
            ':characterIds' => $characterIds
        ];

        return (new self())->find($query);
    }
}