<?php
/**
 * Created by PhpStorm.
 * User: exodus4d
 * Date: 16.02.15
 * Time: 22:10
 */

namespace Exodus4D\Pathfinder\Model\Pathfinder;

use DB\CortexCollection;
use DB\SQL\Schema;
use Exodus4D\Pathfinder\Data\File\FileHandler;
use Exodus4D\Pathfinder\Lib\Config;
use Exodus4D\Pathfinder\Lib\Logging;
use Exodus4D\Pathfinder\Exception;

class MapModel extends AbstractMapTrackingModel {

    /**
     * @var string
     */
    protected $table = 'map';

    /**
     * cache key prefix for getCharactersData();
     */
    const DATA_CACHE_KEY_CHARACTER                  = 'CHARACTERS';

    const ERROR_SLACK_CHANNEL                       = 'Invalid #Slack channel column [%s]';
    const ERROR_DISCORD_CHANNEL                     = 'Invalid #Discord channel column [%s]';

    /**
     * @var array<string, mixed>
     */
    /**
     * fields that can be changed by setData() (map settings dialog)
     * -> 'active' is left out: deactivate a map with DELETE
     */
    const EDITABLE_FIELDS = [
        'scopeId', 'typeId', 'name', 'icon',
        'deleteExpiredConnections', 'deleteEolConnections', 'persistentAliases', 'persistentSignatures',
        'trackAbyssalJumps', 'allowUnknownSystems', 'granularK162', 'allowGroups', 'logActivity', 'logHistory',
        'slackWebHookURL', 'slackUsername', 'slackIcon', 'slackChannelHistory', 'slackChannelRally',
        'discordUsername', 'discordWebHookURLRally', 'discordWebHookURLHistory'
    ];

    protected $fieldConf = [
        'active' => [
            'type' => Schema::DT_BOOL,
            'nullable' => false,
            'default' => 1,
            'index' => true,
            'activity-log' => true
        ],
        'scopeId' => [
            'type' => Schema::DT_INT,
            'index' => true,
            'belongs-to-one' => \Exodus4D\Pathfinder\Model\Pathfinder\MapScopeModel::class,
            'constraint' => [
                [
                    'table' => 'map_scope',
                    'on-delete' => 'CASCADE'
                ]
            ],
            'validate' => 'notDry',
            'activity-log' => true
        ],
        'typeId' => [
            'type' => Schema::DT_INT,
            'index' => true,
            'belongs-to-one' => \Exodus4D\Pathfinder\Model\Pathfinder\MapTypeModel::class,
            'constraint' => [
                [
                    'table' => 'map_type',
                    'on-delete' => 'CASCADE'
                ]
            ],
            'validate' => 'notDry',
            'activity-log' => true
        ],
        'ownerCorporationId' => [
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
        'ownerAllianceId' => [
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
        'name' => [
            'type' => Schema::DT_VARCHAR128,
            'nullable' => false,
            'default' => '',
            'activity-log' => true,
            'validate' => true
        ],
        'icon' => [
            'type' => Schema::DT_VARCHAR128,
            'nullable' => false,
            'default' => '',
            'activity-log' => true
        ],
        'deleteExpiredConnections' => [
            'type' => Schema::DT_BOOL,
            'nullable' => false,
            'default' => 1,
            'activity-log' => true
        ],
        'deleteEolConnections' => [
            'type' => Schema::DT_BOOL,
            'nullable' => false,
            'default' => 1,
            'activity-log' => true
        ],
        'persistentAliases' => [
            'type' => Schema::DT_BOOL,
            'nullable' => false,
            'default' => 1,
            'activity-log' => true
        ],
        'persistentSignatures' => [
            'type' => Schema::DT_BOOL,
            'nullable' => false,
            'default' => 1,
            'activity-log' => true
        ],
        'trackAbyssalJumps' => [
            'type' => Schema::DT_BOOL,
            'nullable' => false,
            'default' => 1,
            'activity-log' => true
        ],
        'allowUnknownSystems' => [
            'type' => Schema::DT_BOOL,
            'nullable' => false,
            'default' => 1,
            'activity-log' => true
        ],
        'granularK162' => [
            'type' => Schema::DT_BOOL,
            'nullable' => false,
            'default' => 1,
            'activity-log' => true
        ],
        'allowGroups' => [
            'type' => Schema::DT_BOOL,
            'nullable' => false,
            'default' => 1,
            'activity-log' => true
        ],
        'logActivity' => [
            'type' => Schema::DT_BOOL,
            'nullable' => false,
            'default' => 1,
            'activity-log' => true
        ],
        'logHistory' => [
            'type' => Schema::DT_BOOL,
            'nullable' => false,
            'default' => 0,
            'activity-log' => true
        ],
        'slackWebHookURL' => [
            'type' => Schema::DT_VARCHAR128,
            'nullable' => false,
            'default' => '',
            'validate' => true
        ],
        'slackUsername' => [
            'type' => Schema::DT_VARCHAR128,
            'nullable' => false,
            'default' => '',
            'activity-log' => true
        ],
        'slackIcon' => [
            'type' => Schema::DT_VARCHAR128,
            'nullable' => false,
            'default' => '',
            'activity-log' => true
        ],
        'slackChannelHistory' => [
            'type' => Schema::DT_VARCHAR128,
            'nullable' => false,
            'default' => '',
            'activity-log' => true
        ],
        'slackChannelRally' => [
            'type' => Schema::DT_VARCHAR128,
            'nullable' => false,
            'default' => '',
            'activity-log' => true
        ],
        'discordUsername' => [
            'type' => Schema::DT_VARCHAR128,
            'nullable' => false,
            'default' => '',
            'activity-log' => true
        ],
        'discordWebHookURLRally' => [
            'type' => Schema::DT_VARCHAR256,
            'nullable' => false,
            'default' => '',
            'validate' => true
        ],
        'discordWebHookURLHistory' => [
            'type' => Schema::DT_VARCHAR256,
            'nullable' => false,
            'default' => '',
            'validate' => true
        ],
        'systems' => [
            'has-many' => [\Exodus4D\Pathfinder\Model\Pathfinder\SystemModel::class, 'mapId']
        ],
        'connections' => [
            'has-many' => [\Exodus4D\Pathfinder\Model\Pathfinder\ConnectionModel::class, 'mapId']
        ],
        'mapGroups' => [
            'has-many' => [\Exodus4D\Pathfinder\Model\Pathfinder\MapGroupModel::class, 'mapId']
        ],
        'mapCharacters' => [
            'has-many' => [\Exodus4D\Pathfinder\Model\Pathfinder\CharacterMapModel::class, 'mapId']
        ],
        'mapCorporations' => [
            'has-many' => [\Exodus4D\Pathfinder\Model\Pathfinder\CorporationMapModel::class, 'mapId']
        ],
        'mapAlliances' => [
            'has-many' => [\Exodus4D\Pathfinder\Model\Pathfinder\AllianceMapModel::class, 'mapId']
        ]
    ];

    /**
     * set data by associative array
     * @param  $data
     */
    public function setData( array $data): void{
        foreach((array)$data as $key => $value){
            if(!is_array($value)){
                if(in_array($key, self::EDITABLE_FIELDS, true)){
                    $this->$key = $value;
                }
            }else{
                // special array data
                if($key == 'scope'){
                    $this->scopeId = (int)$value['id'];
                }elseif($key == 'type'){
                    $this->typeId = (int)$value['id'];
                }
            }
        }
    }

    /**
     * get data
     * -> this includes system and connection data as well
     * @param bool $noCache
     * @return mixed|object|null
     * @throws Exception\ConfigException
     */
    public function getData(bool $noCache = false){
        // check if there is cached data
        if($noCache || is_null($mapDataAll = $this->getCacheData())){
            // no cached map data found

            $mapData                                        = (object) [];
            $mapData->id                                    = $this->id;
            $mapData->name                                  = $this->name;
            $mapData->icon                                  = $this->icon;
            $mapData->deleteExpiredConnections              = $this->deleteExpiredConnections;
            $mapData->deleteEolConnections                  = $this->deleteEolConnections;
            $mapData->persistentAliases                     = $this->persistentAliases;
            $mapData->persistentSignatures                  = $this->persistentSignatures;
            $mapData->trackAbyssalJumps                     = $this->trackAbyssalJumps;
            $mapData->allowUnknownSystems                   = $this->allowUnknownSystems;
            $mapData->granularK162                          = $this->granularK162;
            $mapData->allowGroups                           = $this->allowGroups;

            // map scope
            $mapData->scope                                 = (object) [];
            $mapData->scope->id                             = $this->scopeId->id;
            $mapData->scope->name                           = $this->scopeId->name;
            $mapData->scope->label                          = $this->scopeId->label;

            // map type
            $mapData->type                                  = (object) [];
            $mapData->type->id                              = $this->typeId->id;
            $mapData->type->name                            = $this->typeId->name;
            $mapData->type->classTab                        = $this->typeId->classTab;

            // map logging
            $mapData->logging                               = (object) [];
            $mapData->logging->activity                     = $this->isActivityLogEnabled();
            $mapData->logging->history                      = $this->isHistoryLogEnabled();

            // map Slack logging
            $mapData->logging->slackHistory                 = $this->isSlackChannelEnabled('slackChannelHistory');
            $mapData->logging->slackRally                   = $this->isSlackChannelEnabled('slackChannelRally');
            $mapData->logging->slackUsername                = $this->slackUsername;
            $mapData->logging->slackIcon                    = $this->slackIcon;
            $mapData->logging->slackChannelHistory          = $this->slackChannelHistory;
            $mapData->logging->slackChannelRally            = $this->slackChannelRally;

            // map Discord logging
            $mapData->logging->discordRally                 = $this->isDiscordChannelEnabled('discordWebHookURLRally');
            $mapData->logging->discordUsername              = $this->discordUsername;

            // map access
            $mapData->access                                = (object) [];
            $mapData->access->character                     = [];
            $mapData->access->corporation                   = [];
            $mapData->access->alliance                      = [];

            $mapData->created                               = (object) [];
            $mapData->created->created                      = strtotime($this->created);
            if(is_object($this->createdCharacterId)){
                $mapData->created->character                = $this->createdCharacterId->getData();
            }

            $mapData->updated                               = (object) [];
            $mapData->updated->updated                      = strtotime($this->updated);
            if(is_object($this->updatedCharacterId)){
                $mapData->updated->character                = $this->updatedCharacterId->getData();
            }

            // get access object data ---------------------------------------------------------------------------------
            if($this->isPrivate()){
                $characters = $this->getCharacters();
                $characterData = [];
                foreach($characters as $character){
                    $characterData[] = $character->getData();
                }
                $mapData->access->character = $characterData;
            }elseif($this->isCorporation()){
                $corporations = $this->getCorporations();
                $corporationData = [];

                foreach($corporations as $corporation){
                    $corporationData[] = $corporation->getData();
                }
                $mapData->access->corporation = $corporationData;
            }elseif($this->isAlliance()){
                $alliances = $this->getAlliances();
                $allianceData = [];

                foreach($alliances as $alliance){
                    $allianceData[] = $alliance->getData();
                }
                $mapData->access->alliance = $allianceData;
            }

            // merge all data -----------------------------------------------------------------------------------------
            $mapDataAll = (object) [];
            $mapDataAll->mapData = $mapData;

            // map group data -----------------------------------------------------------------------------------------
            $mapDataAll->groups = $this->getGroupsData();

            // map system data ----------------------------------------------------------------------------------------
            $mapDataAll->systems = $this->getSystemsData();

            // map connection data ------------------------------------------------------------------------------------
            $mapDataAll->connections = $this->getConnectionsData();

            // max caching time for a map
            // the cached date has to be cleared manually on any change
            // this includes system, connection,... changes (all dependencies)
            $this->updateCacheData($mapDataAll, '', self::DEFAULT_CACHE_TTL);
        }

        return $mapDataAll;
    }

    /**
     * validate name column
     * @param string $key
     * @param string $val
     * @return bool
     * @throws Exception\ValidationException
     */
    protected function validate_name(string $key, string $val) : bool {
        $valid = true;
        if(mb_strlen($val) < 3){
            $valid = false;
            $this->throwValidationException($key);
        }
        return $valid;
    }

    /**
     * validate Slack WebHook URL
     * @param string $key
     * @param string $val
     * @return bool
     * @throws Exception\ValidationException
     */
    protected function validate_slackWebHookURL(string $key, string $val) : bool {
        return $this->validate_WebHookURL($key, $val, 'slack');
    }

    /**
     * validate Discord History WebHook URL
     * @param string $key
     * @param string $val
     * @return bool
     * @throws Exception\ValidationException
     */
    protected function validate_discordWebHookURLHistory(string $key, string $val) : bool {
        return $this->validate_WebHookURL($key, $val, 'discord');
    }

    /**
     * validate Discord Rally WebHook URL
     * @param string $key
     * @param string $val
     * @return bool
     * @throws Exception\ValidationException
     */
    protected function validate_discordWebHookURLRally(string $key, string $val) : bool {
        return $this->validate_WebHookURL($key, $val, 'discord');
    }

    /**
     * validate Slack/Discord WebHook URL
     * @param string $key
     * @param string $val
     * @param string $type
     * @return bool
     * @throws Exception\ValidationException
     */
    protected function validate_WebHookURL(string $key, string $val, string $type) : bool {
        $valid = true;
        if( !empty($val) ){
            $hosts = [
                'slack' => ['hooks.slack.com'],
                'discord' => ['discord.com', 'discordapp.com', 'ptb.discordapp.com']
            ];

            if(
                !\Audit::instance()->url($val) ||
                !in_array(parse_url($val, PHP_URL_HOST), $hosts[$type])
            ){
                $valid = false;
                $this->throwValidationException($key);
            }
        }
        return $valid;
    }

    /**
     * webhook URLs are secrets -> not part of getData() (sent to every client with map access)
     * -> only for the map settings dialog (map_update right), see Rest\Map::get()
     * @return \stdClass
     */
    public function getWebhookData() : \stdClass {
        $webhookData                            = (object) [];
        $webhookData->slackWebHookURL           = $this->slackWebHookURL;
        $webhookData->discordWebHookURLRally    = $this->discordWebHookURLRally;
        $webhookData->discordWebHookURLHistory  = $this->discordWebHookURLHistory;
        return $webhookData;
    }

    /**
     * icon is a Font Awesome class (e.g. 'fa-desktop') -> used as CSS class in JS
     * @param mixed $icon
     * @return string
     */
    protected function set_icon($icon){
        $icon = is_string($icon) ? trim($icon) : '';
        return preg_match('/^fa-[a-z0-9-]{1,60}$/', $icon) ? $icon : 'fa-desktop';
    }

    /**
     * @param string|int $channel
     * @return string
     */
    protected function set_slackChannelHistory(string|int $channel){
        return $this->formatSlackChannelName($channel);
    }

    /**
     * @param string|int $channel
     * @return string
     */
    protected function set_slackChannelRally(string|int $channel){
        return $this->formatSlackChannelName($channel);
    }

    /**
     * convert a Slack channel name into correct format
     * @param string|int $channel
     * @return string
     */
    private function formatSlackChannelName(string|int $channel){
        $channel = strtolower(str_replace(' ','', trim(trim((string)$channel), '#@')));
        if($channel){
            $channel = '#' . $channel;
        }
        return $channel;
    }

    /**
     * Event "Hook" function
     * @param self $self
     * @param array<string, mixed> $pkeys
     */
    public function afterInsertEvent($self, $pkeys): void{
        $self->clearCacheData();
        $self->logActivity('mapCreate');
    }

    /**
     * Event "Hook" function
     * @param self $self
     * @param array<string, mixed> $pkeys
     */
    public function afterUpdateEvent($self, $pkeys): void{
        $self->clearCacheData();

        $activity = ($self->isActive()) ? 'mapUpdate' : 'mapDelete';
        $self->logActivity($activity);
    }

    /**
     * Event "Hook" function
     * @param self $self
     * @param array<string, mixed> $pkeys
     */
    public function afterEraseEvent($self, $pkeys): void{
        $self->clearCacheData();
        $self->deleteLogFile();
    }

    /**
     * see parent
     */
    #[\Override]
    public function clearCacheData(): void{
        parent::clearCacheData();

        // clear character data with map access as well!
        parent::clearCacheDataWithPrefix(self::DATA_CACHE_KEY_CHARACTER);
    }

    /**
     * get blank system model pre-filled with default SDE data
     * -> check for "inactive" systems on this map first!
     * @param int $systemId
     * @return SystemModel
     * @throws \Exception
     */
    public function getNewSystem(?int $systemId, ?string $securityClass = null) : SystemModel {
        // check for "inactive" system (only for known systems)
        $system = ($systemId !== null) ? $this->getSystemByCCPId($systemId) : null;
        if(is_null($system)){
            /**
             * NO ->rel() here! we work with unsaved models
             * @var SystemModel $system
             */
            $system = self::getNew('SystemModel');
            $system->systemId = $systemId;
            $system->mapId = $this;
            if($systemId === null && $securityClass !== null){
                $system->securityClass = $securityClass;
            }
            $system->setType();
        }

        $system->setActive(true);

        return $system;
    }

    /**
     * get blank connection model for given source/target systems
     * @param SystemModel $sourceSystem
     * @param SystemModel $targetSystem
     * @return ConnectionModel
     * @throws \Exception
     */
    public function getNewConnection(SystemModel $sourceSystem, SystemModel $targetSystem) : ConnectionModel {
        /**
         * @var ConnectionModel $connection
         */
        $connection = self::getNew('ConnectionModel');
        $connection->mapId = $this;
        $connection->source = $sourceSystem;
        $connection->target = $targetSystem;
        return $connection;
    }

    /**
     * search for a system by id
     * @param int $id
     * @return SystemModel|null
     */
    public function getSystemById(int $id) : ?SystemModel {
        /**
         * @var SystemModel $system
         */
        $system = $this->rel('systems');
        $system->filterRel();

        $filters = [
            self::getFilter('id', $id),
            self::getFilter('mapId', $this->_id),
            self::getFilter('active', true)
        ];

        return $system->findone($this->mergeFilter($filters)) ? : null;
    }

    /**
     * search for a system by CCPs systemId
     * -> "active" column is NOT checked
     * -> removed systems become "active" = 0
     * @param int $systemId
     * @param  $addFilters
     * @return SystemModel|null
     */
    public function getSystemByCCPId(int $systemId,  array $addFilters = []) : ?SystemModel {
        /**
         * @var SystemModel $system
         */
        $system = $this->rel('systems');
        $system->filterRel();

        $filters = [
            self::getFilter('systemId', $systemId),
            self::getFilter('mapId', $this->_id)
        ];

        // add optional filter -> e.g. search for "active = 1" system
        foreach($addFilters as $filter){
            $filters[] = $filter;
        }

        return $system->findone($this->mergeFilter($filters)) ? : null;
    }

    /**
     * get systems in this map
     * @return CortexCollection|array<array-key, mixed>
     */
    protected function getSystems(){
        $filters = [
            self::getFilter('active', true)
        ];

        return $this->relFind('systems', $this->mergeFilter($filters)) ? : [];
    }

    /**
     * get all group data for this map
     * @return \stdClass[]
     */
    public function getGroupsData() : array {
        $groupsData = [];
        $filters = [self::getFilter('active', true)];

        if($groups = $this->relFind('mapGroups', $this->mergeFilter($filters))){
            foreach($groups as $group){
                /**
                 * @var MapGroupModel $group
                 */
                $groupsData[] = $group->getData();
            }
        }

        return $groupsData;
    }

    /**
     * get all system data for all systems in this map
     * @return \stdClass[]
     */
    public function getSystemsData() : array {
        $systemsData = [];

        foreach($this->getSystems() as $system){
            /**
             * @var SystemModel $system
             */
            $systemsData[] = $system->getData();
        }

        // orderBy x-Coordinate for smoother frontend animation (left to right)
        usort($systemsData, fn($sysDataA, $sysDataB) => $sysDataA->position->x <=> $sysDataB->position->x);

        return $systemsData;
    }

    /**
     * search for a connection by id
     * @param int $id
     * @return ConnectionModel|null
     */
    public function getConnectionById(int $id) : ?ConnectionModel {
        /**
         * @var ConnectionModel $connection
         */
        $connection = $this->rel('connections');
        $connection->filterRel();

        $filters = [
            self::getFilter('id', $id),
            self::getFilter('mapId', $this->_id),
            self::getFilter('active', true)
        ];

        return $connection->findone($this->mergeFilter($filters)) ? : null;
    }

    /**
     * get connections in this map
     * -> $connectionIds can be used for filter
     * @param null $connectionIds
     * @param string $scope
     * @return CortexCollection|array<array-key, mixed>
     */
    public function getConnections($connectionIds = null, $scope = ''){
        $filters = [
            self::getFilter('source', 0, '>'),
            self::getFilter('target', 0, '>')
        ];

        if(!empty($scope)){
            $filters[] = self::getFilter('scope', $scope);
        }

        if(!empty($connectionIds)){
            $filters[] = self::getFilter('id', $connectionIds, 'IN');
        }

        return $this->relFind('connections', $this->mergeFilter($filters)) ? : [];
    }

    /**
     * get all connection data in this map
     * @return \stdClass[]
     */
    public function getConnectionsData() : array {
        $connectionsData = [];

        foreach($this->getConnections() as $connection){
            /**
             * @var ConnectionModel $connection
             */
            $connectionsData[] = $connection->getData(true);
        }

        return $connectionsData;
    }

    /**
     * get all structures data for this map
     * @param int $systemId
     * @return array<string, mixed>
     */
    public function getStructuresData(int $systemId) : array {
        $structuresData = [];
        $corporations = $this->getAllCorporations();

        foreach($corporations as $corporation){
            // corporations should be unique
            if( !isset($structuresData[$corporation->_id]) ){
                // get all structures for current corporation
                $corporationStructuresData = $corporation->getStructuresData($systemId);
                if( !empty($corporationStructuresData) ){
                    // corporation has structures
                    $structuresData[$corporation->_id] = [
                        'id' => $corporation->_id,
                        'name' => $corporation->name,
                        'structures' => $corporationStructuresData
                    ];
                }
            }
        }

        return $structuresData;
    }

    /**
     * set map access for an object (character, corporation or alliance)
     * @param CharacterModel|CorporationModel|AllianceModel $obj
     * @return bool
     * @throws \Exception
     */
    public function setAccess(CharacterModel|CorporationModel|AllianceModel $obj) : bool {
        $newAccessGranted = false;

        if($obj instanceof CharacterModel){
            // check whether the user has already map access
            $result = $this->relFindOne('mapCharacters', self::getFilter('characterId', $obj->_id));
            if(!$result){
                // grant access for the character
                $characterMap = self::getNew('CharacterMapModel');
                $characterMap->characterId = $obj;
                $characterMap->mapId = $this;
                if($characterMap->save()){
                    $newAccessGranted = true;
                }
            }
        }elseif($obj instanceof CorporationModel){
            // check whether the corporation already has map access
            $result = $this->relFindOne('mapCorporations', self::getFilter('corporationId', $obj->_id));
            if(!$result){
                // grant access for this corporation
                $corporationMap = self::getNew('CorporationMapModel');
                $corporationMap->corporationId = $obj;
                $corporationMap->mapId = $this;
                if($corporationMap->save()){
                    $newAccessGranted = true;
                }
            }
        }elseif($obj instanceof AllianceModel){
            // check whether the alliance already has map access
            $result = $this->relFindOne('mapAlliances', self::getFilter('allianceId', $obj->_id));
            if(!$result){
                $allianceMap = self::getNew('AllianceMapModel');
                $allianceMap->allianceId = $obj;
                $allianceMap->mapId = $this;
                if($allianceMap->save()){
                    $newAccessGranted = true;
                }
            }
        }
        return $newAccessGranted;
    }

    /**
     * @param array<string, mixed> $stack
     * @return array<string, mixed>
     */
    public function compareAccess( $stack) : array {
        $result = [];
        if($this->valid()){
            if($this->isPrivate()){
                $result = $this->mapCharacters ? $this->mapCharacters->compare($stack, 'characterId') : ['new' => $stack];
            }elseif($this->isCorporation()){
                $result = $this->mapCorporations ? $this->mapCorporations->compare($stack, 'corporationId') : ['new' => $stack];
            }elseif($this->isAlliance()){
                $result = $this->mapAlliances ? $this->mapAlliances->compare($stack, 'allianceId') : ['new' => $stack];
            }
        }
        return $result;
    }

    /**
     * @param int $id
     * @return int
     */
    public function removeFromAccess(int $id) : int {
        $count = 0;
        if($id && $this->valid()){
            $result = null;
            if($this->isPrivate()){
                $result = $this->relFindOne('mapCharacters', self::getFilter('characterId', $id));
            }elseif($this->isCorporation()){
                $result = $this->relFindOne('mapCorporations', self::getFilter('corporationId', $id));
            }elseif($this->isAlliance()){
                $result = $this->relFindOne('mapAlliances', self::getFilter('allianceId', $id));
            }

            if($result && $result->erase()){
                $count++;
            }
        }
        return $count;
    }

    /**
     * clear map access for entities that do not match the map "mapType"
     * @return int
     */
    public function clearAccessByType() : int {
        $count = 0;
        if($this->valid()){
            if($this->isPrivate()){
                $count = $this->clearAccess(['corporation', 'alliance']);
            }elseif($this->isCorporation()){
                $count = $this->clearAccess(['character', 'alliance']);
            }elseif($this->isAlliance()){
                $count = $this->clearAccess(['character', 'corporation']);
            }
        }
        return $count;
    }

    /**
     * clear access for a given type of objects
     * @param  $clearKeys
     * @return int
     */
    public function clearAccess( array $clearKeys = ['character', 'corporation', 'alliance']) : int {
        $count = 0;
        foreach($clearKeys as $key){
            $field = null;
            switch($key){
                case 'character': $field = 'mapCharacters'; break;
                case 'corporation': $field = 'mapCorporations'; break;
                case 'alliance': $field = 'mapAlliances'; break;
            }

            if($this->$field){
                foreach((array)$this->$field as $model){
                    if($model->erase()){
                        $count++;
                    }
                }
            }
        }
        return $count;
    }

    /**
     * checks whether a character has access to this map or not
     * @param CharacterModel $characterModel
     * @return bool
     */
    #[\Override]
    public function hasAccess(CharacterModel $characterModel) : bool {
        $hasAccess = false;

        if($this->valid()){
            // get all maps the user has access to
            // this includes corporation and alliance maps
            foreach($characterModel->getMaps() as $map){
                if($map->_id === $this->_id){
                    $hasAccess = true;
                    break;
                }
            }
        }

        return $hasAccess;
    }

    /**
     * set the owner of a corporation or alliance map
     * -> called when the map is created or its type changes
     * -> private maps have no owner field (the creator owns them)
     * @param CharacterModel|CorporationModel|AllianceModel|null $owner
     */
    public function setOwner(CharacterModel|CorporationModel|AllianceModel|null $owner) : void {
        $this->set('ownerCorporationId', ($this->isCorporation() && $owner instanceof CorporationModel) ? $owner : null);
        $this->set('ownerAllianceId', ($this->isAlliance() && $owner instanceof AllianceModel) ? $owner : null);
    }

    /**
     * get the stored owner of a corporation or alliance map
     * @return CorporationModel|AllianceModel|null
     */
    public function getOwner() : CorporationModel|AllianceModel|null {
        $owner = null;
        if($this->isCorporation()){
            $owner = $this->get('ownerCorporationId');
        }elseif($this->isAlliance()){
            $owner = $this->get('ownerAllianceId');
        }
        return ($owner instanceof CorporationModel || $owner instanceof AllianceModel) ? $owner : null;
    }

    /**
     * checks whether a character may act as the map owner (delete the map, change sharing or type)
     * -> SUPER admins: every map
     * -> private map: the creator. No creator, or the creator no longer has access -> every character with access
     * -> corporation map: CORPORATION admins whose current corporation is the owner corporation
     * -> alliance map: CORPORATION admins whose current corporation is the executor of the owner alliance
     * -> no owner stored (or no executor) -> SUPER admins only
     * @param CharacterModel $characterModel
     * @return bool
     */
    public function isOwnedBy(CharacterModel $characterModel) : bool {
        if(!$this->valid()){
            return false;
        }

        $roleName = $characterModel->getRoleName();
        if($roleName === 'SUPER'){
            return true;
        }

        if($this->isPrivate()){
            $creator = $this->get('createdCharacterId');
            if(!$creator instanceof CharacterModel){
                return true;
            }
            $accessIds = array_map(fn(CharacterModel $character) => (int)$character->_id, $this->getCharacters());
            if(!in_array((int)$creator->_id, $accessIds, true)){
                return true;
            }
            return (int)$characterModel->_id === (int)$creator->_id;
        }

        if($roleName !== 'CORPORATION' || !($corporation = $characterModel->getCorporation())){
            return false;
        }

        if($this->isCorporation()){
            $ownerCorporationId = (int)$this->get('ownerCorporationId', true);
        }elseif($this->isAlliance() && ($alliance = $this->getOwner()) instanceof AllianceModel){
            $ownerCorporationId = (int)$alliance->getExecutorCorporationId();
        }else{
            return false;
        }

        return $ownerCorporationId && $ownerCorporationId === (int)$corporation->_id;
    }

    /**
     * get all (private) characters for this map
     * @return CharacterModel[]
     */
    private function getCharacters(){
        $characters = [];
        $filter = ['active = ?', 1];

        $this->filter('mapCharacters', $filter);

        if($this->mapCharacters){
            foreach($this->mapCharacters as $characterMapModel){
                $characters[] = $characterMapModel->characterId;
            }
        }

        return $characters;
    }

    /**
     * get corporations that have access to this map
     * @return CorporationModel[]
     */
    private function getCorporations() : array {
        $corporations = [];

        if($this->isCorporation()){
            $this->filter('mapCorporations', ['active = ?', 1]);

            if($this->mapCorporations){
                foreach($this->mapCorporations as $mapCorporation){
                    $corporations[$mapCorporation->corporationId->_id] = $mapCorporation->corporationId;
                }
            }
        }

        return $corporations;
    }

    /**
     * get alliances that have access to this map
     * @return AllianceModel[]
     */
    public function getAlliances() : array {
        $alliances = [];

        if($this->isAlliance()){
            $this->filter('mapAlliances', ['active = ?', 1]);

            if($this->mapAlliances){
                foreach($this->mapAlliances as $mapAlliance){
                    $alliances[] = $mapAlliance->allianceId;
                }
            }
        }

        return $alliances;
    }

    /**
     * get all character models that are currently online "viewing" this map
     * @param  $options filter options
     * @return CharacterModel[]
     */
    private function getAllCharacters( array $options = []) : array {
        $characters = [];

        if($this->isPrivate()){
            // add active character for each user
            foreach($this->getCharacters() as $character){
                $characters[] = $character;
            }
        }elseif($this->isCorporation()){
            $corporations = $this->getCorporations();

            foreach($corporations as $corporation){
                $characters = array_merge($characters, $corporation->getCharacters([], $options));
            }
        }elseif($this->isAlliance()){
            $alliances = $this->getAlliances();

            foreach($alliances as $alliance){
                $characters = array_merge($characters, $alliance->getCharacters([], $options));
            }
        }

        return $characters;
    }

    /**
     * get data for ALL characters with map access
     * -> The result of this function is cached!
     * @param  $options
     * @return array<string, mixed>|null|\stdClass
     * @throws \Exception
     */
    public function getCharactersData( array $options = []){
        // check if there is cached data
        $charactersData = $this->getCacheData(self::DATA_CACHE_KEY_CHARACTER);

        if(is_null($charactersData)){
            $charactersData = [];
            $characters = $this->getAllCharacters($options);

            foreach($characters as $character){
                $charactersData[] = $character->getData(true);
            }

            // cache active characters (if found)
            if(!empty($charactersData)){
                $this->updateCacheData($charactersData, self::DATA_CACHE_KEY_CHARACTER, 5);
            }
        }

        return $charactersData;
    }

    /**
     * get all corporations that have access
     * -> for private maps -> get corporations from characters
     * -> for corporation maps -> get corporations
     * -> for alliance maps -> get corporations from alliances
     * @return CorporationModel[]
     */
    public function getAllCorporations() : array {
        $corporations = [];

        if($this->isPrivate()){
            foreach($this->getCharacters() as $character){
                if(
                    $character->hasCorporation() &&
                    !array_key_exists($character->get('corporationId', true), $corporations)
                ){
                    $corporations[$character->getCorporation()->_id] = $character->getCorporation();
                }
            }
        }elseif($this->isCorporation()){
            $corporations = $this->getCorporations();
        }elseif($this->isAlliance()){
            foreach($this->getAlliances() as $alliance){
                foreach($alliance->getCharacters() as $character){
                    if(
                        $character->hasCorporation() &&
                        !array_key_exists($character->get('corporationId', true), $corporations)
                    ){
                        $corporations[$character->getCorporation()->_id] = $character->getCorporation();
                    }
                }
            }
        }

        return $corporations;
    }

    /**
     * @param string $action
     * @return Logging\LogInterface
     * @throws Exception\ConfigException
     * @throws \Exception
     */
    #[\Override]
    public function newLog(string $action = '') : Logging\LogInterface{
        $logChannelData = $this->getLogChannelData();
        $logObjectData = $this->getLogObjectData();
        $log = (new Logging\MapLog($action, $logChannelData))->setTempData($logObjectData);

        // update map history *.log files -----------------------------------------------------------------------------
        if($this->isHistoryLogEnabled()){
            // check socket config
            if(Config::validSocketConnect(Config::getSocketUri())){
                $log->addHandler('socket', 'json', $this->getSocketConfig());
            }else{
                // update log file local (slow)
                $log->addHandler('stream', 'json', $this->getStreamConfig());
            }
        }

        // send map history to Slack channel --------------------------------------------------------------------------
        $slackChannelKey = 'slackChannelHistory';
        if($this->isSlackChannelEnabled($slackChannelKey)){
            $log->addHandler('slackMap', null, $this->getSlackWebHookConfig($slackChannelKey));
            $log->addHandlerGroup('slackMap');
        }

        // send map history to Discord channel ------------------------------------------------------------------------
        $discordChannelKey = 'discordWebHookURLHistory';
        if($this->isDiscordChannelEnabled($discordChannelKey)){
            $log->addHandler('discordMap', null, $this->getDiscordWebHookConfig($discordChannelKey));
            $log->addHandlerGroup('discordMap');
        }

        // update map activity ----------------------------------------------------------------------------------------
        $log->logActivity($this->isActivityLogEnabled());

        return $log;
    }

    /**
     * @return MapModel
     */
    public function getMap() : MapModel{
        return $this;
    }

    /**
     * get object relevant data for model log channel
     * @return array<string, mixed>
     */
    public function getLogChannelData() : array {
        return [
            'channelId' => $this->_id,
            'channelName' => $this->name
        ];
    }
    /**
     * get object relevant data for model log object
     * @return array<string, mixed>
     */
    public function getLogObjectData() : array {
        return [
            'objId' => $this->_id,
            'objName' => $this->name
        ];
    }

    /**
     * map log formatter callback
     * @return \Closure
     */
    protected function getLogFormatter(){
        return function(&$rowDataObj): void{
            unset($rowDataObj['extra']);
        };
    }

    /**
     * check if "activity logging" is enabled for this map type
     * @return bool
     */
    public function isActivityLogEnabled() : bool {
        return $this->logActivity && (bool) Config::getMapsDefaultConfig($this->typeId->name)['log_activity_enabled'];
    }

    /**
     * check if "history logging" is enabled for this map type
     * @return bool
     */
    public function isHistoryLogEnabled() : bool {
        return $this->logHistory && (bool) Config::getMapsDefaultConfig($this->typeId->name)['log_history_enabled'];
    }

    /**
     * check if "Slack WebHook" is enabled for this map type
     * @param string $channel
     * @return bool
     * @throws Exception\ConfigException
     */
    public function isSlackChannelEnabled(string $channel) : bool {
        $enabled = false;
        // check global Slack status
        if((bool)Config::getPathfinderData('slack.status')){
            // check global map default config for this channel
            $defaultMapConfigKey = match ($channel) {
                'slackChannelHistory' => 'send_history_slack_enabled',
                'slackChannelRally' => 'send_rally_slack_enabled',
                default => throw new Exception\ConfigException(sprintf(self::ERROR_SLACK_CHANNEL, $channel)),
            };

            if((bool) Config::getMapsDefaultConfig($this->typeId->name)[$defaultMapConfigKey]){
                $config = $this->getSlackWebHookConfig($channel);
                if(($config->slackWebHookURL ?? null) && ($config->slackChannel ?? null)){
                    $enabled = true;
                }
            }
        }

        return $enabled;
    }

    /**
     * check if "Discord WebHook" is enabled for this map type
     * @param string $channel
     * @return bool
     * @throws Exception\ConfigException
     */
    public function isDiscordChannelEnabled(string $channel) : bool {
        $enabled = false;
        // check global Slack status
        if((bool)Config::getPathfinderData('discord.status')){
            // check global map default config for this channel
            $defaultMapConfigKey = match ($channel) {
                'discordWebHookURLHistory' => 'send_history_discord_enabled',
                'discordWebHookURLRally' => 'send_rally_discord_enabled',
                default => throw new Exception\ConfigException(sprintf(self::ERROR_DISCORD_CHANNEL, $channel)),
            };

            if((bool) Config::getMapsDefaultConfig($this->typeId->name)[$defaultMapConfigKey]){
                $config = $this->getDiscordWebHookConfig($channel);
                if($config->slackWebHookURL ?? null){
                    $enabled = true;
                }
            }
        }

        return $enabled;
    }

    /**
     * get config for stream logging
     * @param bool $abs absolute path
     * @return \stdClass
     */
    public function getStreamConfig(bool $abs = false) : \stdClass{
        $config = (object) [];
        $config->stream = '';
        if( $this->getF3()->exists('PATHFINDER.HISTORY.LOG', $dir) ){
            $config->stream .= $abs ? $this->getF3()->get('ROOT') . '/' : './';
            $config->stream .= $dir . 'map/map_' . $this->_id . '.log';
            $config->stream = $this->getF3()->fixslashes($config->stream);
        }
        return $config;
    }

    /**
     * get config for Socket connection (e.g. where to send log data)
     * @return \stdClass
     */
    public function getSocketConfig() : \stdClass{
        $config = (object) [];
        $config->dsn = Config::getSocketUri();
        $config->streamConf = $this->getStreamConfig(true);
        return $config;
    }

    /**
     * get Config for Slack WebHook cURL calls
     * -> https://api.slack.com/incoming-webhooks
     * @param string $channel
     * @return \stdClass
     */
    public function getSlackWebHookConfig(string $channel = '') : \stdClass{
        $config = (object) [];
        $config->slackWebHookURL = $this->slackWebHookURL;
        $config->slackUsername = $this->slackUsername;
        $config->slackIcon = $this->slackIcon;
        if($channel && $this->exists($channel) && !empty($this->$channel)){
            $config->slackChannel = $this->$channel;
        }
        return $config;
    }

    /**
     * get Config for Discord WebHook cURL calls
     * @param string $channel
     * @return \stdClass
     */
    public function getDiscordWebHookConfig(string $channel = '') : \stdClass {
        $config = (object) [];
        $config->slackUsername = $this->discordUsername;
        if($channel && $this->exists($channel) && !empty($this->$channel)){
            $config->slackWebHookURL = $this->$channel;
        }
        return $config;
    }

    /**
     * get Config for SMTP connection and recipient address
     * @param string $type
     * @param bool $addJson
     * @return \stdClass
     */
    /**
     * checks whether this map is private map
     * @return bool
     */
    public function isPrivate() : bool {
        return ($this->typeId->id === 2);
    }

    /**
     * checks whether this map is corporation map
     * @return bool
     */
    public function isCorporation() : bool {
        return ($this->typeId->id === 3);
    }

    /**
     * checks whether this map is alliance map
     * @return bool
     */
    public function isAlliance() : bool {
        return ($this->typeId->id === 4);
    }

    /**
     *
     * @return mixed|null
     */
    public function getScope(){
        $scope = null;
        if( $this->scopeId->isActive() ){
            $scope = $this->scopeId;
        }
        return $scope;
    }

    /**
     * get deeplink url for map
     * -> optional return link for map + system
     * @param int $systemId
     * @return string
     */
    public function getDeeplinkUrl(int $systemId = 0) : string {
        $url = '';
        if( !$this->dry() ){
            $param =  rawurlencode(base64_encode($this->_id));
            $param .=  $systemId ? '_' . rawurlencode(base64_encode((string) $systemId)) : '';
            $url = $this->getF3()->get('SCHEME') . '://' . $this->getF3()->get('HOST') . $this->getF3()->alias('map', ['*' => '/' . $param]);
        }
        return $url;
    }

    /**
     * get log file data
     * @param int $offset
     * @param int $limit
     * @return array<string, mixed>
     */
    #[\Override]
    public function getLogData(int $offset = FileHandler::LOG_FILE_OFFSET, int $limit = FileHandler::LOG_FILE_LIMIT) : array {
        $streamConf = $this->getStreamConfig();

        $rowFormatter = $this->getLogFormatter();
        $rowParser = function(string &$rowData, array &$data) use ($rowFormatter){
            if( !empty($rowDataObj = (array)json_decode($rowData, true)) ){
                $rowFormatter($rowDataObj);
                $data[] = $rowDataObj;
            }
        };

        return FileHandler::instance()->readFileReverse($streamConf->stream, $offset, $limit, $rowParser);
    }

    /**
     * save a system to this map
     * @param SystemModel $system
     * @param CharacterModel $character
     * @param int $posX
     * @param int $posY
     * @param bool $reuseOnDuplicate map tracking: another request may insert the same system between the existence check
     *                               and this save. The unique (mapId, systemId) index rejects the second insert.
     *                               Return the saved row then, instead of throwing
     * @return false|SystemModel
     * @throws \PDOException
     */
    public function saveSystem(SystemModel $system, CharacterModel $character, $posX = 10, $posY = 0, bool $reuseOnDuplicate = false){
        $systemId = $system->systemId;
        $system->setActive(true);
        $system->mapId = $this->id;
        $system->posX = $posX;
        $system->posY = $posY;

        try{
            /**
             * @var false|SystemModel $saved
             */
            $saved = $system->save($character);
            return $saved;
        }catch(\PDOException $e){
            // 1062: duplicate entry. Only the (mapId, systemId) key is handled
            $isDuplicate = (int)($e->errorInfo[1] ?? 0) === 1062 && str_contains($e->getMessage(), 'system___mapId__systemId');
            $existing = ($reuseOnDuplicate && $isDuplicate && $systemId) ? $this->getSystemByCCPId((int)$systemId, [self::getFilter('active', true)]) : null;

            if(!$existing){
                throw $e;
            }

            return $existing;
        }
    }

    /**
     * search for a connection by (source -> target) system ids
     * -> this also searches the revers way (target -> source)
     * @param SystemModel $sourceSystem
     * @param SystemModel $targetSystem
     * @return ConnectionModel|null
     */
    public function searchConnection(SystemModel $sourceSystem, SystemModel $targetSystem) : ?ConnectionModel {
        $connection = null;

        // check if both systems belong to this map
        if(
            $sourceSystem->get('mapId', true) === $this->_id &&
            $targetSystem->get('mapId', true) === $this->_id
        ){
            $filter = $this->mergeFilter([
                $this->mergeFilter([self::getFilter('source', $sourceSystem->id, '=', 'A'), self::getFilter('target', $targetSystem->id, '=', 'A')]),
                $this->mergeFilter([self::getFilter('source', $targetSystem->id, '=', 'B'), self::getFilter('target', $sourceSystem->id, '=', 'B')])
            ], 'or');

            $connection = $this->relFindOne('connections', $filter);
        }

        return $connection;
    }

    /**
     * @see parent
     */
    public function filterRel() : void {
        $this->filter('connections', self::getFilter('active', true));
    }

    /**
     * save new connection
     * -> connection scope/type is automatically added
     * @param ConnectionModel $connection
     * @param CharacterModel $character
     * @return false|ConnectionModel
     */
    public function saveConnection(ConnectionModel $connection, CharacterModel $character){
        $connection->mapId = $this;
        return $connection->save($character);
    }

    /**
     * delete existing log file
     */
    protected function deleteLogFile(): void {
        $config = $this->getStreamConfig();
        if(is_file($config->stream)){
            // try to set write access
            if(!is_writable($config->stream)){
                chmod($config->stream, 0666);
            }
            @unlink($config->stream);
        }
    }

    /**
     * get all active characters (with active log)
     * grouped by systems
     * @return \stdClass
     * @throws \Exception
     */
    public function getUserData(){

        // get systems for this map
        // the getData() function is cached. So this is more suitable than getSystems();
        $mapDataAll = $this->getData();

        // get data of characters which have with map access
        $activeUserCharactersData = $this->getCharactersData(['hasLog' => true]);

        $mapUserData = (object)[];
        $mapUserData->config = (object)[];
        $mapUserData->config->id = $this->id;
        $mapUserData->data = (object)[];
        $mapUserData->data->systems = [];
        foreach($mapDataAll->systems as $systemData){
            $systemUserData = (object)[];
            $systemUserData->id = $systemData->systemId;
            $systemUserData->user = [];

            // check if a system has active characters
            foreach($activeUserCharactersData as $key => $activeUserCharacterData){
                if(isset($activeUserCharacterData->log)){
                    // user as log data
                    if($systemData->systemId !== null && $activeUserCharacterData->log->system->id == $systemData->systemId){
                        $systemUserData->user[] = $activeUserCharacterData;

                        // remove user from array -> speed up looping over characters.
                        // each userCharacter can only be active in a SINGLE system
                        unset($activeUserCharactersData[$key]);
                    }
                }else{
                    // character has NO log data. If its an corp/ally map not each member is active
                    // -> character is not relevant for this function!
                    unset($activeUserCharactersData[$key]);
                }
            }

            // add system if active users were found
            if(count($systemUserData->user) > 0){
                $mapUserData->data->systems[] = $systemUserData;
            }
        }

        return $mapUserData;
    }

    /**
     * @param CharacterModel|null $characterModel
     * @return false|ConnectionModel|MapModel
     */
    #[\Override]
    public function save(?CharacterModel $characterModel = null){
        /**
         * @var MapModel $mapModel
         */
        $mapModel = parent::save($characterModel);

        return $mapModel;
    }

    /**
     * get all maps
     * @param  $mapIds
     * @param  $options
     * @return CortexCollection
     */
    public static function getAll( array $mapIds = [],  array $options = []){
        $query = [
            'id IN :mapIds',
            ':mapIds' => $mapIds
        ];
        if( !($options['addInactive'] ?? false) ){
            $query[0] .= ' AND active = :active';
            $query[':active'] = 1;
        }

        return (new self())->find($query);
    }
}
