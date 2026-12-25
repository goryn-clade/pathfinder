<?php
/**
 * Created by PhpStorm.
 * User: exodus4d
 * Date: 16.02.15
 * Time: 20:23
 */

namespace Exodus4D\Pathfinder\Controller\Api;

use Exodus4D\Pathfinder\Lib\Config;
use Exodus4D\Pathfinder\Controller;
use Exodus4D\Pathfinder\Exception;
use Exodus4D\Pathfinder\Data\File\FileHandler;
use Exodus4D\Pathfinder\Model\AbstractModel;
use Exodus4D\Pathfinder\Model\Pathfinder;
use Exodus4D\Pathfinder\Model\Universe;

/**
 * Map controller
 * Class Map
 * @package Controller\Api
 */
class Map extends Controller\AccessController {

    // cache keys
    const CACHE_KEY_INIT                            = 'CACHED_INIT';
    const CACHE_KEY_USER_DATA                       = 'CACHED.USER_DATA.%s';
    const CACHE_KEY_HISTORY                         = 'CACHED_MAP_HISTORY_%s';

    /**
     * get user data cache key
     * @param int $mapId
     * @return string
     */
    protected function getUserDataCacheKey(int $mapId): string {
        return sprintf(self::CACHE_KEY_USER_DATA, 'MAP_' . $mapId);
    }

    /**
     * get log history data cache key
     * @param int $mapId
     * @return string
     */
    protected function getHistoryDataCacheKey(int $mapId): string {
        return sprintf(self::CACHE_KEY_HISTORY, 'MAP_' . $mapId);
    }

    /**
     * Get all required static config data for program initialization
     * @param \Base $f3
     * @throws \Exception
     */
    public function initData(\Base $f3): void{
        $validInitData = true;
        $ttl = 60 * 60;

        if(!$exists = $f3->exists(self::CACHE_KEY_INIT, $return)){
            $return = (object) [];
            $return->error = [];

            // static program data ------------------------------------------------------------------------------------
            $return->timer = Config::getPathfinderData('timer');

            // get all available map types ----------------------------------------------------------------------------
            $mapType = Pathfinder\AbstractPathfinderModel::getNew('MapTypeModel');
            $rows = $mapType->find('active = 1');

            // default map type config
            $mapsDefaultConfig = Config::getMapsDefaultConfig();
            $mapTypeData = [];
            foreach((array)$rows as $rowData){
                $data = [
                    'id' => $rowData->id,
                    'label' => $rowData->label,
                    'class' => $rowData->class,
                    'classTab' => $rowData->classTab,
                    'defaultConfig' => $mapsDefaultConfig[$rowData->name] ?? null
                ];
                $mapTypeData[$rowData->name] = $data;
            }
            $return->mapTypes = $mapTypeData;

            $validInitData = $validInitData ? !empty($mapTypeData) : $validInitData;

            // get all available map scopes ---------------------------------------------------------------------------
            $mapScope = Pathfinder\AbstractPathfinderModel::getNew('MapScopeModel');
            $rows = $mapScope->find('active = 1');
            $mapScopeData = [];
            foreach((array)$rows as $rowData){
                $data = [
                    'id' => $rowData->id,
                    'label' => $rowData->label
                ];
                $mapScopeData[$rowData->name] = $data;
            }
            $return->mapScopes = $mapScopeData;

            $validInitData = $validInitData ? !empty($mapScopeData) : $validInitData;

            // get all available system status ------------------------------------------------------------------------
            $systemStatus = Pathfinder\AbstractPathfinderModel::getNew('SystemStatusModel');
            $rows = $systemStatus->find('active = 1');
            $systemScopeData = [];
            foreach((array)$rows as $rowData){
                $data = [
                    'id' => $rowData->id,
                    'label' => $rowData->label,
                    'class' => $rowData->class
                ];
                $systemScopeData[$rowData->name] = $data;
            }
            $return->systemStatus = $systemScopeData;

            $validInitData = $validInitData ? !empty($systemScopeData) : $validInitData;

            // get all available system types -------------------------------------------------------------------------
            $systemType = Pathfinder\AbstractPathfinderModel::getNew('SystemTypeModel');
            $rows = $systemType->find('active = 1');
            $systemTypeData = [];
            foreach((array)$rows as $rowData){
                $data = [
                    'id' => $rowData->id,
                    'name' => $rowData->name
                ];
                $systemTypeData[$rowData->name] = $data;
            }
            $return->systemType = $systemTypeData;

            $validInitData = $validInitData ? !empty($systemTypeData) : $validInitData;

            // get available connection scopes ------------------------------------------------------------------------
            $connectionScope = Pathfinder\AbstractPathfinderModel::getNew('ConnectionScopeModel');
            $rows = $connectionScope->find('active = 1');
            $connectionScopeData = [];
            foreach((array)$rows as $rowData){
                $data = [
                    'id' => $rowData->id,
                    'label' => $rowData->label,
                    'connectorDefinition' => $rowData->connectorDefinition
                ];
                $connectionScopeData[$rowData->name] = $data;
            }
            $return->connectionScopes = $connectionScopeData;

            $validInitData = $validInitData ? !empty($connectionScopeData) : $validInitData;

            // get available character status -------------------------------------------------------------------------
            $characterStatus = Pathfinder\AbstractPathfinderModel::getNew('CharacterStatusModel');
            $rows = $characterStatus->find('active = 1');
            $characterStatusData = [];
            foreach((array)$rows as $rowData){
                $data = [
                    'id' => $rowData->id,
                    'name' => $rowData->name,
                    'class' => $rowData->class
                ];
                $characterStatusData[$rowData->name] = $data;
            }
            $return->characterStatus = $characterStatusData;

            $validInitData = $validInitData ? !empty($characterStatusData) : $validInitData;

            // route search config ------------------------------------------------------------------------------------
            $return->routeSearch = [
                'defaultCount'          => Config::getPathfinderData('route.search_default_count'),
                'maxDefaultCount'       => Config::getPathfinderData('route.max_default_count'),
                'limit'                 => Config::getPathfinderData('route.limit')
            ];

            // get program routes -------------------------------------------------------------------------------------
            $return->routes = [
                'ssoLogin' => $this->getF3()->alias('sso', ['action' => 'requestAuthorization'])
            ];

            // get third party APIs -----------------------------------------------------------------------------------
            $return->url = [
                'ccpImageServer'        => Config::getPathfinderData('api.ccp_image_server'),
                'zKillboard'            => Config::getPathfinderData('api.z_killboard'),
                'eveeye'                => Config::getPathfinderData('api.eveeye'),
                'dotlan'                => Config::getPathfinderData('api.dotlan'),
                'anoik'                 => Config::getPathfinderData('api.anoik'),
                'eveScout'              => Config::getPathfinderData('api.eve_scout')
            ];

            // get Plugin config --------------------------------------------------------------------------------------
            $return->plugin = [
                'modules'               => Config::getPluginConfig('modules')
            ];

            // Character default config -------------------------------------------------------------------------------
            $return->character = [
                'autoLocationSelect'    => (bool)Config::getPathfinderData('character.auto_location_select')
            ];

            // Slack integration status -------------------------------------------------------------------------------
            $return->slack = [
                'status'                => (bool)Config::getPathfinderData('slack.status')
            ];

            // Slack integration status -------------------------------------------------------------------------------
            $return->discord = [
                'status'                => (bool)Config::getPathfinderData('discord.status')
            ];

            // structure status ---------------------------------------------------------------------------------------
            $structureStatus = Pathfinder\StructureStatusModel::getAll();
            $structureStatusData = [];
            foreach($structureStatus as $status){
                $structureStatusData[$status->_id] = $status->getData();
            }
            $return->structureStatus = $structureStatusData;

            $validInitData = $validInitData ? !empty($structureStatusData) : $validInitData;

            // get available wormhole types ---------------------------------------------------------------------------
            /**
             * @var Universe\GroupModel $groupUniverseModel
             */
            $groupUniverseModel = Universe\AbstractUniverseModel::getNew('GroupModel');
            $groupUniverseModel->getById(Config::ESI_GROUP_WORMHOLE_ID);
            $wormholesData = [];
            /**
             * @var Universe\TypeModel $typeModel
             */
            foreach($types = $groupUniverseModel->getTypes(false) as $typeModel){
                if(
                    ($wormholeData = $typeModel->getWormholeData()) &&
                    mb_strlen((string)$wormholeData->name) === 4
                ){
                    $wormholesData[$wormholeData->name] = $wormholeData;
                }
            }
            ksort($wormholesData);
            $return->wormholes = $wormholesData;

            $validInitData = $validInitData ? !empty($wormholesData) : $validInitData;

            // universe category data ---------------------------------------------------------------------------------
            /**
             * @var Universe\CategoryModel $categoryUniverseModel
             */
            $categoryUniverseModel = Universe\AbstractUniverseModel::getNew('CategoryModel');
            $return->universeCategories = [
                Config::ESI_CATEGORY_SHIP_ID  =>
                    ($categoryUniverseModel->getById(Config::ESI_CATEGORY_SHIP_ID) && $categoryUniverseModel->valid()) ? $categoryUniverseModel->getData(['mass']) : null,
                Config::ESI_CATEGORY_STRUCTURE_ID =>
                    ($categoryUniverseModel->getById(Config::ESI_CATEGORY_STRUCTURE_ID) && $categoryUniverseModel->valid()) ? $categoryUniverseModel->getData() : null,
            ];

            $validInitData = $validInitData ? !count(array_filter($return->universeCategories, fn($v) => empty(array_filter((array)$v->groups)))) : $validInitData;

            // response should not be cached if invalid -> e.g. missing static data
            if($validInitData){
                $f3->set(self::CACHE_KEY_INIT, $return, $ttl);
            }
        }

        // get SSO error messages that should be shown immediately ----------------------------------------------------
        // -> e.g. errors while character switch from previous HTTP requests
        if($f3->exists(Controller\Ccp\Sso::SESSION_KEY_SSO_ERROR, $text)){
            $ssoError = (object) [];
            $ssoError->type = 'error';
            $ssoError->title = 'Login failed';
            $ssoError->text = $text;
            $return->error[] = $ssoError;
            $f3->clear(Controller\Ccp\Sso::SESSION_KEY_SSO_ERROR);
        }elseif($validInitData){
            // no errors and valid data -> send Cache header
            $f3->expire(Config::ttlLeft($exists, $ttl));
        }

        echo json_encode($return);
    }

    /**
     * import new map data
     * @param \Base $f3
     * @throws \Exception
     */
    public function import(\Base $f3): void {
        $importData = (array)$f3->get('POST');
        $mapDataList = (array)($importData['mapData'] ?? []);

        $return = (object) [];
        $return->error = [];
        $return->warning = [];

        if(
            isset($importData['typeId']) &&
            count($mapDataList) > 0
        ){
            $activeCharacter = $this->getCharacter();

            if(!$activeCharacter){
                return;
            }

            /**
             * @var Pathfinder\MapTypeModel $mapType
             */
            $mapType = Pathfinder\AbstractPathfinderModel::getNew('MapTypeModel');
            $mapType->getById((int)$importData['typeId']);

            if( !$mapType->dry() && !$activeCharacter->getMapOwner((int)$mapType->_id) ){
                // corp/alliance map -> character's corp/alliance gets access -> it must exist
                $missingOwnerError = (object) [];
                $missingOwnerError->type = 'error';
                $missingOwnerError->text = 'You need a ' . $mapType->name . ' to import maps of this type';
                $return->error[] = $missingOwnerError;
            }elseif( !$mapType->dry() && !$activeCharacter->hasMapRight($mapType->_id, 'map_import') ){
                $missingRightError = (object) [];
                $missingRightError->type = 'error';
                $missingRightError->text = 'You do not have the right to import maps of this type';
                $return->error[] = $missingRightError;
            }elseif( !$mapType->dry() ){
                $defaultConfig = Config::getMapsDefaultConfig($mapType->name);
                $freeMapSlots = $activeCharacter->getFreeMapSlots($mapType->name);

                foreach($mapDataList as $mapData){
                    if($freeMapSlots < 1){
                        $maxCountError = (object) [];
                        $maxCountError->type = 'error';
                        $maxCountError->text = 'Map limit reached: max ' . $defaultConfig['max_count'] . ' ' . $mapType->name . ' maps.'
                            .' Delete a map first';
                        $return->error[] = $maxCountError;
                        break;
                    }

                    if(
                        isset($mapData['config']) &&
                        isset($mapData['data'])
                    ){
                        $mapDataConfig = (array)$mapData['config'];
                        $mapDataData = (array)$mapData['data'];

                        /**
                         * @var Pathfinder\MapScopeModel $mapScope
                         */
                        $mapScope = Pathfinder\AbstractPathfinderModel::getNew('MapScopeModel');
                        $mapScope->getById((int)(((array)($mapDataConfig['scope'] ?? []))['id'] ?? 0));

                        if( !$mapScope->dry() ){
                            if(
                                isset($mapDataData['systems']) &&
                                isset($mapDataData['connections'])
                            ){
                                $mapDataSystems = (array)$mapDataData['systems'];
                                $mapDataConnections = (array)$mapDataData['connections'];
                                $systemCount = count($mapDataSystems);
                                if($systemCount <= $defaultConfig['max_systems']){

                                    // new model per map -> no validation errors left over from an earlier map
                                    /**
                                     * @var Pathfinder\MapModel $map
                                     */
                                    $map = Pathfinder\AbstractPathfinderModel::getNew('MapModel');
                                    // SQL inserts take the DB column default, which older installs created as 0 -> use the MapModel default
                                    $map->resetFields(['allowUnknownSystems', 'granularK162']);
                                    try{
                                        $this->importMap($map, $mapType, $mapScope, $mapDataConfig, $mapDataSystems, $mapDataConnections, $activeCharacter);
                                    }catch(\Throwable $e){
                                        $importError = (object) [];
                                        $importError->type = 'error';
                                        $importError->text = 'Map not imported: ';
                                        if($e instanceof Exception\ValidationException){
                                            $importError->text .= $e->getMessage();
                                        }else{
                                            // unexpected error (e.g. TypeError from a bad value) -> log details, keep response generic
                                            AbstractModel::log('Map import failed: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine(), 'ERROR');
                                            $importError->text .= 'map data not valid';
                                        }
                                        $return->error[] = $importError;
                                        continue;
                                    }

                                    $freeMapSlots--;

                                    // broadcast map Access -> and send map Data
                                    $this->broadcastMapAccess($map);
                                }else{
                                    $maxSystemsError = (object) [];
                                    $maxSystemsError->type = 'error';
                                    $maxSystemsError->text = 'Map has to many systems (' . $systemCount . ').'
                                        .' Max system count is ' . $defaultConfig['max_systems'] . ' for ' . $mapType->name . ' maps.';
                                    $return->error[] = $maxSystemsError;
                                }
                            }else{
                                // systems || connections missing
                                $missingConfigError = (object) [];
                                $missingConfigError->type = 'error';
                                $missingConfigError->text = 'Map data not valid (systems || connections) missing';
                                $return->error[] = $missingConfigError;
                            }
                        }else{
                            $unknownMapScope= (object) [];
                            $unknownMapScope->type = 'error';
                            $unknownMapScope->text = 'Map scope unknown!';
                            $return->error[] = $unknownMapScope;
                        }
                    }else{
                        // map config || systems/connections missing
                        $missingConfigError = (object) [];
                        $missingConfigError->type = 'error';
                        $missingConfigError->text = 'Map data not valid (config || data) missing';
                        $return->error[] = $missingConfigError;
                    }
                }
            }else{
                $unknownMapType = (object) [];
                $unknownMapType->type = 'error';
                $unknownMapType->text = 'Map type unknown!';
                $return->error[] = $unknownMapType;
            }
        }else{
            // map data missing
            $missingDataError = (object) [];
            $missingDataError->type = 'error';
            $missingDataError->text = 'Map data missing';
            $return->error[] = $missingDataError;
        }

        echo json_encode($return);
    }

    /**
     * write one imported map (map, systems, connections, access) in a single DB transaction
     * -> on any error nothing of this map is stored and the error is re-thrown
     * @param Pathfinder\MapModel $map
     * @param Pathfinder\MapTypeModel $mapType
     * @param Pathfinder\MapScopeModel $mapScope
     * @param array<string, mixed> $mapDataConfig
     * @param array<mixed> $mapDataSystems
     * @param array<mixed> $mapDataConnections
     * @param Pathfinder\CharacterModel $activeCharacter
     * @throws \Throwable
     */
    protected function importMap(
        Pathfinder\MapModel $map,
        Pathfinder\MapTypeModel $mapType,
        Pathfinder\MapScopeModel $mapScope,
        array $mapDataConfig,
        array $mapDataSystems,
        array $mapDataConnections,
        Pathfinder\CharacterModel $activeCharacter
    ): void {
        $db = $this->getF3()->DB->getDB('PF');

        $db->begin();

        // F3 turns PHP warnings/notices into a 500 response that cannot be caught
        // -> throw them instead, so a bad value in the file rolls back this map
        set_error_handler(function(int $level, string $text, string $file, int $line): bool {
            if(!($level & error_reporting())){
                return false;
            }
            throw new \ErrorException($text, 0, $level, $file, $line);
        });

        try{
            $map->copyfrom($mapDataConfig, ['name', 'icon', 'position', 'locked', 'rallyUpdated', 'rallyPoke']);
            $map->typeId = $mapType;
            $map->scopeId = $mapScope;
            // the importing character's corp/alliance owns an imported corp/alliance map
            $map->setOwner($activeCharacter->getMapOwner((int)$mapType->_id));
            if(!$map->save($activeCharacter) || $map->dry()){
                $this->throwImportValidationError('map', $map->getErrors(), 'Map not valid');
            }

            // new system IDs will be generated
            // therefore we need to temp store a mapping between IDs
            $tempSystemIdMapping = [];
            // systems without systemId (e.g. unknown systems) are not imported
            $skippedSystemIds = [];

            foreach($mapDataSystems as $systemData){
                $systemData = (array)$systemData;
                if(
                    ($oldId = (int)($systemData['id'] ?? 0)) &&
                    ($systemId = (int)($systemData['systemId'] ?? 0))
                ){
                    $system = $map->getNewSystem($systemId);
                    $system->copyfrom($systemData, ['alias', 'status', 'locked', 'rallyUpdated', 'rallyPoke', 'position']);
                    if(!$map->saveSystem($system, $activeCharacter, $system->posX, $system->posY)){
                        $this->throwImportValidationError('systems', $system->getErrors(), 'System ' . $systemId . ' not valid');
                    }

                    $tempSystemIdMapping[$oldId] = $system->_id;
                }elseif($oldId){
                    $skippedSystemIds[] = $oldId;
                }
            }

            /**
             * @var Pathfinder\ConnectionModel $connection
             */
            $connection = Pathfinder\AbstractPathfinderModel::getNew('ConnectionModel');
            $connection->setActivityLogging(false);

            foreach($mapDataConnections as $connectionData){
                $connectionData = (array)$connectionData;
                // source and target must be systems of this file
                $oldSourceId = (int)($connectionData['source'] ?? 0);
                $oldTargetId = (int)($connectionData['target'] ?? 0);
                $sourceSystemId = $tempSystemIdMapping[$oldSourceId] ?? null;
                $targetSystemId = $tempSystemIdMapping[$oldTargetId] ?? null;
                if(!$sourceSystemId || !$targetSystemId){
                    $this->throwImportValidationError('connections', [],
                        array_intersect([$oldSourceId, $oldTargetId], $skippedSystemIds) ?
                            'Connection refers to a system without systemId (unknown systems cannot be imported)' :
                            'Connection refers to a system that is not in the map data'
                    );
                }

                $connection->source = $sourceSystemId;
                $connection->target = $targetSystemId;
                $connection->copyfrom($connectionData, ['scope', 'type']);
                if(!$map->saveConnection($connection, $activeCharacter)){
                    $this->throwImportValidationError('connections', $connection->getErrors(), 'Connection not valid');
                }

                $connection->reset();
            }

            // map access info should not automatically imported
            // -> without access rows nobody could see or delete the map
            $accessObj = match(true){
                $map->isPrivate()       => $activeCharacter,
                $map->isCorporation()   => $activeCharacter->getCorporation(),
                $map->isAlliance()      => $activeCharacter->getAlliance(),
                default                 => false // other map types get no access rows
            };
            if($accessObj !== false && (!$accessObj || !$map->setAccess($accessObj))){
                $this->throwImportValidationError('access', [], 'Map access could not be set for this map type');
            }

            $db->commit();
        }catch(\Throwable $e){
            $db->rollback();
            // activity log rows for this map would point to a map that does not exist
            if($mapId = $map->_id){
                Controller\LogController::instance()->removeActivities((int)$mapId);
            }
            throw $e;
        }finally{
            restore_error_handler();
        }
    }

    /**
     * @param string $field
     * @param array<mixed> $errors validation errors of a model
     * @param string $default message if $errors is empty
     * @throws Exception\ValidationException
     */
    protected function throwImportValidationError(string $field, array $errors, string $default): never {
        $error = reset($errors);
        throw new Exception\ValidationException(is_object($error) && !empty($error->text) ? $error->text : $default, $field);
    }

    /**
     * broadcast characters with map access rights to WebSocket server
     * -> if characters with map access found -> broadcast mapData to them
     * @param Pathfinder\MapModel $map
     * @throws \Exception
     */
    protected function broadcastMapAccess(Pathfinder\MapModel $map): void {
        $mapAccess =  [
            'id' => $map->_id,
            'name' => $map->name,
            'characterIds' => array_map(fn($data) => $data->id, $map->getCharactersData())
        ];

        $this->getF3()->webSocket()->write('mapAccess', $mapAccess);

        // map has (probably) active connections that should receive map Data
        $this->broadcastMap($map, true);
    }

    /**
     * get map access tokens for current character
     * -> send access tokens via TCP Socket for WebSocket auth
     * @param \Base $f3
     * @throws \Exception
     */
    public function getAccessData(\Base $f3): void {
        $return = (object) [];

        $activeCharacter = $this->getCharacter();
        if(!$activeCharacter){
            return;
        }

        $characterData = $activeCharacter->getData(true);
        $maps = $activeCharacter->getMaps();

        // some character data is not required (in WebSocket) -> unset() and keep return small
        if(isset($characterData->corporation->rights)){
            unset($characterData->corporation->rights);
        }

        // HMAC-signed access token bound to the current PHP session
        $nonce = bin2hex(random_bytes(16));
        $sessionId = session_id();
        $secret = (string)getenv('WS_TOKEN_SECRET');
        // fail closed: never issue tokens signed with an empty/short (forgeable) secret. Same rule as websocket/cmd.php
        if(strlen($secret) < 32 || !ctype_xdigit($secret)){
            throw new \Exception('WS_TOKEN_SECRET must be at least 32 hex characters. Generate with: openssl rand -hex 32');
        }
        $token = $nonce . '.' . hash_hmac('sha256', $nonce . ':' . $activeCharacter->_id . ':' . $sessionId, $secret);

        $return->data = [
            'id'            => $activeCharacter->_id,
            'token'         => $token, // character access
            'sessionId'     => $sessionId,
            'characterData' => $characterData,
            'mapData'       => []
        ];

        if($maps){
            foreach($maps as $map){
                $return->data['mapData'][] = [
                    'id'    => $map->_id,
                    'token' => $token, // map access
                    'name'  => $map->name
                ];
            }
        }

        // send Access Data to WebSocket Server and get response (status)
        // if 'OK' -> Socket exists
        $status = '';
        $f3->webSocket()
            ->write('mapConnectionAccess', $return->data)
            ->then(
                function($payload) use (&$status): void {
                    if(($payload['task'] ?? null) != 'error'){
                        $status = (string)$payload['load'];
                    }
                });

        $return->status = $status;

        echo json_encode($return);
    }

    /**
     * update maps with $mapsData where $character has access to
     * @param Pathfinder\CharacterModel $character
     * @param array<string, mixed> $mapsData
     * @return \stdClass
     */
    protected function updateMapsData(Pathfinder\CharacterModel $character,  $mapsData) : \stdClass {
        $return = (object) [];
        $return->error = [];
        $return->mapData = [];

        $mapIdsChanged = [];
        $maps = $character->getMaps();

        if(!empty($mapsData) && !empty($maps)){
            // loop all $mapsData that should be saved
            // -> currently there will only be ONE map data change submitted -> single loop
            foreach($mapsData as $data){
                $systems = [];
                $connections = [];

                // check whether system data and/or connection data is send
                // empty arrays are not included in ajax requests
                if(isset($data['data']['systems'])){
                    $systems = (array)$data['data']['systems'];
                }

                if(isset($data['data']['connections'])){
                    $connections = (array)$data['data']['connections'];
                }

                // check if system data or connection data is send
                if(
                    count($systems) > 0 ||
                    count($connections) > 0
                ){
                    // map changes expected ===========================================================================

                    // loop current user maps and check for changes
                    foreach($maps as $map){
                        // update system data -------------------------------------------------------------------------
                        foreach($systems as $i => $systemData){
                            // check if current system belongs to the current map
                            if($system = $map->getSystemById((int)$systemData['id'])){
                                $system->copyfrom($systemData, ['alias', 'status', 'position', 'locked', 'rallyUpdated', 'rallyPoke']);
                                if($system->save($character)){
                                    if(!in_array($map->_id, $mapIdsChanged)){
                                        $mapIdsChanged[] = $map->_id;
                                    }
                                    // one system belongs to ONE  map -> speed up for multiple maps
                                    unset($systemData[$i]);
                                }else{
                                    $return->error = array_merge($return->error, $system->getErrors());
                                }
                            }
                        }

                        // update connection data ---------------------------------------------------------------------
                        foreach($connections as $i => $connectionData){
                            // check if the current connection belongs to the current map
                            if($connection = $map->getConnectionById((int)$connectionData['id'])){
                                $connection->copyfrom($connectionData, ['scope', 'type', 'endpoints']);
                                if($connection->save($character)){
                                    if(!in_array($map->_id, $mapIdsChanged)){
                                        $mapIdsChanged[] = $map->_id;
                                    }
                                    // one connection belongs to ONE  map -> speed up for multiple maps
                                    unset($connectionData[$i]);
                                }else{
                                    $return->error = array_merge($return->error, $connection->getErrors());
                                }
                            }
                        }
                    }
                }
            }
        }

        foreach($maps as $map){
            // format map Data for return/broadcast
            if($mapData = $this->getFormattedMapData($map)){
                if(in_array($map->_id, $mapIdsChanged)){
                    $this->broadcastMapData($mapData);
                }

                $return->mapData[] = $mapData;
            }
        }

        return $return;
    }

    /**
     * update map data
     * -> function is called continuously (trigger) by any active client
     * @param \Base $f3
     * @throws \Exception
     */
    public function updateData(\Base $f3): void{
        $postData = (array)$f3->get('POST');
        $mapsData = (array)($postData['mapData'] ?? []);
        $userDataRequired = (bool)($postData['getUserData'] ?? false);

        $activeCharacter = $this->getCharacter();
        if(!$activeCharacter){
            echo json_encode([]);
            return;
        }

        $return = $this->updateMapsData($activeCharacter, $mapsData);

        // if userData is requested -> add it as well
        // -> Only first trigger call should request this data!
        if($userDataRequired && ($user = $activeCharacter->getUser())) {
            $return->userData = $user->getData();
        }

        echo json_encode($return);
    }

    /**
     * onUnload map sync
     * @see https://developer.mozilla.org/docs/Web/API/Navigator/sendBeacon
     * @param \Base $f3
     * @throws \Exception
     */
    public function updateUnloadData(\Base $f3): void{
        $postData = (array)$f3->get('POST');

        if(!empty($mapsData = (string)($postData['mapData'] ?? ''))){
            $mapsData = (array)json_decode($mapsData, true);
            if(($jsonError = json_last_error()) === JSON_ERROR_NONE){
                if($activeCharacter = $this->getCharacter()){
                    $this->updateMapsData($activeCharacter, $mapsData);
                }
            }
        }

        // sent by navigator.sendBeacon() -> no "X-Requested-With" header, so F3 treats it as a page request
        // -> do not render the index view
        $this->setTemplate('');
    }

    /**
     * update map data api
     * -> function is called continuously by any active client
     * @param \Base $f3
     * @throws \Exception
     */
    public function updateUserData(\Base $f3): void{
        $postData = (array)$f3->get('POST');
        $mapIds = (array)($postData['mapIds'] ?? []);
        $getMapUserData = (bool)($postData['getMapUserData'] ?? false);
        $mapTracking = (bool)($postData['mapTracking'] ?? false);
        $systemData = (array)($postData['systemData'] ?? []);
        $newSystemPositions = (array)($postData['newSystemPositions'] ?? []);
        $activeCharacter = $this->getCharacter();

        if(!$activeCharacter){
            echo json_encode(['error' => 'No active character']);
            return;
        }

        $return = (object)[];

        // update current location
        // -> suppress temporary timeout errors
        $activeCharacter = $activeCharacter->updateLog();

        if( !empty($mapIds) ){
            // IMPORTANT for now -> just update a single map (save performance)
            $mapId = (int)reset($mapIds);
            // get map and check map access
            if( !is_null($map = $activeCharacter->getMap($mapId)) ){
                // check character log (current system) and manipulate map (e.g. add new system)
                if($mapTracking){
                    $map = $this->updateMapByCharacter($map, $activeCharacter, $newSystemPositions);
                }

                // mapUserData ----------------------------------------------------------------------------------------
                if($getMapUserData){
                    $cacheKey = $this->getUserDataCacheKey($mapId);
                    if( !$f3->exists($cacheKey, $mapUserData) ){
                        $mapUserData = $map->getUserData();

                        // cache time (seconds) should be equal or less than request trigger time
                        // prevent request flooding
                        $responseTTL = (int)Config::getPathfinderData('timer.update_server_user_data.delay') / 1000;
                        $f3->set($cacheKey, $mapUserData, $responseTTL);
                    }
                    $return->mapUserData[] = $mapUserData;
                }

                // systemData -----------------------------------------------------------------------------------------
                if(
                    $mapId === (int)($systemData['mapId'] ?? 0) &&
                    !is_null($system = $map->getSystemById((int)$systemData['id']))
                ){
                    // data for currently selected system
                    $return->system = $system->getData();
                    $return->system->signatures = $system->getSignaturesData();
                    $return->system->sigHistory = $system->getSignaturesHistory();
                    $return->system->structures = $system->getStructuresData();
                }
            }
        }

        // get current user data -> this should not be cached because each user has different personal data
        // even if they have multiple characters using the same map!
        if($user = $activeCharacter->getUser()){
            $return->userData = $user->getData();
        }

        // add error (if exists)
        $return->error = [];

        echo json_encode($return);
    }

    /**
     * update map connections/systems based on $character´s location logs
     * @param Pathfinder\MapModel $map
     * @param Pathfinder\CharacterModel $character
     * @param array<string, mixed> $newSystemPositions
     * @return Pathfinder\MapModel
     * @throws \Exception
     */
    protected function updateMapByCharacter(Pathfinder\MapModel $map, Pathfinder\CharacterModel $character,  $newSystemPositions = []) : Pathfinder\MapModel {
        // map changed. update cache (system/connection) changed
        $mapDataChanged = false;

        if(
            ( $mapScope = $map->getScope() ) &&
            ( $mapScope->name != 'none' ) && // tracking is disabled for map
            ( $targetLog = $character->getLog() )
        ){
            // character is currently in a system
            $targetSystemId = (int)$targetLog->systemId;

            // get 'character log' from source system. If not log found -> assume $sourceLog == $targetLog
            $sourceLog = $character->getLogPrevSystem($map->_id, $targetSystemId) ? : $targetLog;
            $sourceSystemId = (int)$sourceLog->systemId;

            if($sourceSystemId){
                $defaultPositions = (array)($newSystemPositions['defaults'] ?? []);
                $currentPosition = (array)($newSystemPositions['location'] ?? []);

                $sourceSystem = null;
                $targetSystem = null;

                $sourceExists = false;
                $targetExists = false;

                $sameSystem = false;

                // system coordinates for system tha might be added next
                $systemOffsetX = 130;
                $systemOffsetY = 0;
                $systemPosX = ((int)$defaultPositions[0]['x']) ? : 0;
                $systemPosY = ((int)$defaultPositions[0]['y']) ? : 30;

                // check if previous (solo) system is already on the map ----------------------------------------------
                $sourceSystem = $map->getSystemByCCPId($sourceSystemId, [AbstractModel::getFilter('active', true)]);

                // if systems don´t already exists on map -> get "blank" system
                // -> required for system type check (e.g. wormhole, k-space)
                if($sourceSystem){
                    // system exists
                    $sourceExists = true;
                }else{
                    // system not exists -> get"blank" system
                    $sourceSystem = $map->getNewSystem($sourceSystemId);
                }

                // check if source and target systems are equal -------------------------------------------------------
                if($sourceSystemId === $targetSystemId){
                    $sameSystem = true;
                    $targetExists = $sourceExists;
                    $targetSystem = $sourceSystem;
                }elseif($targetSystemId){
                    // check if target system is already on this map
                    $targetSystem = $map->getSystemByCCPId($targetSystemId, [AbstractModel::getFilter('active', true)]);

                    if($targetSystem){
                        $targetExists = true;

                        if(isset($currentPosition['systemId']) && $targetSystemId === (int)$currentPosition['systemId']){
                            $systemPosX = (int)$currentPosition['position']['x'];
                            $systemPosY = (int)$currentPosition['position']['y'];
                        }
                    }else{
                        $targetSystem = $map->getNewSystem($targetSystemId);
                    }
                }

                // make sure we have system objects to work with
                // -> in case SDE does not have system they are null -> we can´t do anything
                if(
                    $sourceSystem &&
                    $targetSystem
                ){
                    $addSourceSystem = false;
                    $addTargetSystem = false;
                    $addConnection = false;
                    $route = [];

                    switch($mapScope->name){
                        case 'all':
                            if($sameSystem){
                                $addSourceSystem = true;
                            }else{
                                $addSourceSystem = true;
                                $addTargetSystem = true;
                                $addConnection = true;
                            }
                            break;
                        case 'k-space':
                            if($sameSystem){
                                if($sourceSystem->isKspace()){
                                    $addSourceSystem = true;
                                }
                            }elseif(
                                $sourceSystem->isKspace() ||
                                $targetSystem->isKspace()
                            ){
                                $addSourceSystem = true;
                                $addTargetSystem = true;
                                $addConnection = true;
                            }
                            break;
                        case 'wh':
                        default:
                            if($sameSystem){
                                if($sourceSystem->isWormhole()){
                                    $addSourceSystem = true;
                                }
                            }elseif(
                                $sourceSystem->isWormhole() ||
                                $targetSystem->isWormhole()
                            ){
                                $addSourceSystem = true;
                                $addTargetSystem = true;
                                $addConnection = true;
                            }elseif(
                                !$sourceSystem->isWormhole() &&
                                !$targetSystem->isWormhole() &&
                                $sourceSystem->systemId !== null &&
                                $targetSystem->systemId !== null
                            ){
                                // check distance between systems (in jumps)
                                // -> if > 1 it is !very likely! a wormhole
                                $route = (new Controller\Api\Rest\Route())->searchRoute($sourceSystem->systemId, $targetSystem->systemId, 1);

                                if(!$route['routePossible']){
                                    $addSourceSystem = true;
                                    $addTargetSystem = true;
                                    $addConnection = true;
                                }
                            }
                            break;
                    }

                    // check for "abyss" systems =====================================================================
                    if(!$map->trackAbyssalJumps){
                        if(
                            $sourceSystem->isAbyss() ||
                            $targetSystem->isAbyss()
                        ){
                            $addConnection = false;

                            if($sourceSystem->isAbyss()){
                                $addSourceSystem = false;
                            }

                            if($targetSystem->isAbyss()){
                                $addTargetSystem = false;
                            }
                        }
                    }

                    // save source system =============================================================================
                    if(
                        $addSourceSystem &&
                        $sourceSystem &&
                        !$sourceExists
                    ){
                        $sourceSystem = $map->saveSystem($sourceSystem, $character, $systemPosX, $systemPosY, true);
                        // get updated maps object
                        if($sourceSystem){
                            $map = $sourceSystem->mapId;
                            $sourceExists = true;
                            $mapDataChanged = true;

                            if(!empty($defaultPositions[1])){
                                $systemPosX = (int)$defaultPositions[1]['x'];
                                $systemPosY = (int)$defaultPositions[1]['y'];
                            }else{
                                // increase system position (prevent overlapping)
                                $systemPosX = $sourceSystem->posX + $systemOffsetX;
                                $systemPosY = $sourceSystem->posY + $systemOffsetY;
                            }
                        }
                    }

                    // save target system =============================================================================
                    if(
                        $addTargetSystem &&
                        $targetSystem &&
                        !$targetExists
                    ){
                        $targetSystem = $map->saveSystem($targetSystem, $character, $systemPosX, $systemPosY, true);
                        // get updated maps object
                        if($targetSystem){
                            $map = $targetSystem->mapId;
                            $mapDataChanged = true;
                            $targetExists = true;
                        }
                    }

                    if(
                        !$sameSystem &&
                        $sourceExists &&
                        $targetExists &&
                        $sourceSystem &&
                        $targetSystem
                    ){
                        $connection = $map->searchConnection($sourceSystem, $targetSystem);

                        // save connection ============================================================================
                        if(
                            $addConnection &&
                            !$connection
                        ){
                            // .. do not add connection if character got "podded" -------------------------------------
                            if($targetLog->shipTypeId == 670){
                                // refresh clone data from ESI — login-time data may be stale
                                $character->updateCloneData();

                                if($character->cloneLocationId){
                                    if(
                                        (
                                            'station' == $character->cloneLocationType &&
                                            $character->cloneLocationId == $targetLog->stationId
                                        ) || (
                                            'structure' == $character->cloneLocationType &&
                                            $character->cloneLocationId == $targetLog->structureId
                                        )
                                    ){
                                        if(empty($route) && $sourceSystem->systemId !== null && $targetSystem->systemId !== null){
                                            $route = (new Controller\Api\Rest\Route())->searchRoute($sourceSystem->systemId, $targetSystem->systemId, 1);
                                        }

                                        if(!empty($route) && !$route['routePossible']){
                                            $addConnection = false;
                                        }
                                    }
                                }
                            }

                            // .. do not add connection to/from trade hub systems (cannot spawn wormholes) ---------------
                            // Jita, Amarr, Dodixie, Rens, Hek
                            $tradeHubSystems = [30000142, 30002187, 30002659, 30002510, 30002053];
                            if(
                                in_array($targetSystemId, $tradeHubSystems) ||
                                in_array($sourceSystemId, $tradeHubSystems)
                            ){
                                if(empty($route) && $sourceSystem->systemId !== null && $targetSystem->systemId !== null){
                                    $route = (new Controller\Api\Rest\Route())->searchRoute($sourceSystem->systemId, $targetSystem->systemId, 1);
                                }

                                if(!empty($route) && !$route['routePossible']){
                                    $addConnection = false;
                                }
                            }

                            if($addConnection){
                                $connection = $map->getNewConnection($sourceSystem, $targetSystem);
                                $connection = $map->saveConnection($connection, $character);
                                // get updated maps object
                                if($connection){
                                    $map = $connection->mapId;
                                    $mapDataChanged = true;
                                }
                            }
                        }

                        // log jump mass ==============================================================================
                        if(
                            $connection &&
                            $connection->isWormhole()
                        ){
                            $connection->logMass($targetLog);
                        }
                    }
                }
            }
        }

        if($mapDataChanged){
            $this->broadcastMap($map);
        }

        return $map;
    }

    /**
     * get connectionData
     * @param \Base $f3
     * @throws \Exception
     */
    public function getConnectionData(\Base $f3): void{
        $postData = (array)$f3->get('POST');

        $addData = (array)($postData['addData'] ?? []);
        $filterData = (array)($postData['filterData'] ?? []);
        $connectionData = [];

        if($mapId = (int)($postData['mapId'] ?? 0)){
            $activeCharacter = $this->getCharacter();

            /**
             * @var Pathfinder\MapModel $map
             */
            $map = Pathfinder\AbstractPathfinderModel::getNew('MapModel');
            $map->getById($mapId);

            if($map->hasAccess($activeCharacter)){
                // get specific connections by id
                $connectionIds = null;
                if(is_array($postData['connectionIds'] ?? null)){
                    $connectionIds = array_map(intval(...), $postData['connectionIds']);
                }

                $connections = $map->getConnections($connectionIds, 'wh');
                foreach($connections as $connection){
                    $check = true;
                    $data =  $connection->getData(in_array('signatures', $addData), in_array('logs', $addData));
                    // filter result
                    if(in_array('signatures', $filterData) && !$data->signatures){
                        $check = false;
                    }

                    if(in_array('logs', $filterData) && !$data->logs){
                        $check = false;
                    }

                    if($check){
                        $connectionData[] = $data;
                    }
                }
            }
        }

        echo json_encode($connectionData);
    }

    /**
     * get map log data
     * @param \Base $f3
     * @throws \Exception
     */
    public function getLogData(\Base $f3): void{
        $postData = (array)$f3->get('POST');
        $return = (object) [];
        $return->data = [];

        // validate query parameters
        $return->query = [
            'mapId'     => (int)($postData['mapId'] ?? 0),
            'offset'    => FileHandler::validateOffset( (int)($postData['offset'] ?? 0) ),
            'limit'     => FileHandler::validateLimit( (int)($postData['limit'] ?? 0) )
        ];

        if($mapId = (int)($postData['mapId'] ?? 0)){
            $activeCharacter = $this->getCharacter();

            /**
             * @var Pathfinder\MapModel $map
             */
            $map = Pathfinder\AbstractPathfinderModel::getNew('MapModel');
            $map->getById($mapId);

            if($map->hasAccess($activeCharacter)){
                $cacheKey = $this->getHistoryDataCacheKey($mapId);
                if($return->query['offset'] === 0){
                    // check cache
                    $return->data = $f3->get($cacheKey);
                }

                if(empty($return->data)){
                    $return->data = $map->getLogData($return->query['offset'], $return->query['limit']);
                    if(
                        $return->query['offset'] === 0 &&
                        !empty($return->data))
                    {
                        $f3->set($cacheKey, $return->data, (int)Config::getPathfinderData('history.cache'));
                    }
                }
            }
        }

        echo json_encode($return);
    }

}
