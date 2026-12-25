<?php
/**
 * Created by PhpStorm.
 * User: exodus4d
 * Date: 17.05.15
 * Time: 20:43
 */

namespace Exodus4D\Pathfinder\Model\Pathfinder;

use DB\SQL\Schema;
use Exodus4D\Pathfinder\Lib\Config;

class AllianceModel extends AbstractPathfinderModel {

    /**
     * @var string
     */
    protected $table = 'alliance';

    /**
     * cache key: executor corporation recently loaded from ESI, %s = alliance id
     */
    const CACHE_KEY_EXECUTOR = 'ALLIANCE_EXECUTOR_%s';

    /**
     * max age (seconds) of the stored executor corporation before ESI is asked again
     */
    const EXECUTOR_TTL = 3600;

    /**
     * @var array<string, mixed>
     */
    protected $fieldConf = [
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
        'ticker' => [
            'type' => Schema::DT_VARCHAR128,
            'nullable' => false,
            'default' => ''
        ],
        'shared' => [
            'type' => Schema::DT_BOOL,
            'nullable' => false,
            'default' => 0
        ],
        'executorCorporationId' => [
            'type' => Schema::DT_INT,
            'nullable' => true,
            'default' => null
        ],
        'allianceCharacters' => [
            'has-many' => [\Exodus4D\Pathfinder\Model\Pathfinder\CharacterModel::class, 'allianceId']
        ],
        'mapAlliances' => [
            'has-many' => [\Exodus4D\Pathfinder\Model\Pathfinder\AllianceMapModel::class, 'allianceId']
        ]
    ];

    /**
     * get all alliance data
     * @return \stdClass
     */
    public function getData(){
        $allianceData = (object) [];

        $allianceData->id = $this->id;
        $allianceData->name = $this->name;
        $allianceData->shared = $this->shared;

        return $allianceData;
    }

    /**
     * Event "Hook" function
     * return false will stop any further action
     * @param self $self
     * @param $pkeys
     * @return bool
     */
    #[\Override]
    /**
     * @param array<string, mixed> $pkeys
     */
    public function beforeUpdateEvent($self, $pkeys) : bool {
        // if model changed, 'update' col needs to be updated as well
        // -> data no longer "outdated"
        $this->touch('updated');

        return parent::beforeUpdateEvent($self, $pkeys);
    }

    /**
     * get all maps for this alliance
     * @return array|mixed
     */
    public function getMaps(){
        $maps = [];
        $this->filterRel();

        if($this->mapAlliances){
            $mapCount = 0;
            foreach($this->mapAlliances as $mapAlliance){
                if(
                    $mapAlliance->mapId->isActive() &&
                    $mapCount < Config::getMapsDefaultConfig('alliance')['max_count']
                ){
                    $maps[] = $mapAlliance->mapId;
                    $mapCount++;
                }
            }
        }

        return $maps;
    }

    /**
     * get all characters in this alliance
     * @param array<string, mixed> $characterIds
     * @param array<string, mixed> $options
     * @return CharacterModel[]
     */
    public function getCharacters(array $characterIds = [],  $options = []) : array {
        $characters = [];
        $filter = ['active = ?', 1];

        if( !empty($characterIds) ){
            $filter[0] .= ' AND id IN (?)';
            $filter[] =  $characterIds;
        }

        $this->filter('allianceCharacters', $filter);

        if($options['hasLog'] ?? false){
            // just characters with active log data
            $this->has('allianceCharacters.characterLog', ['active = ?', 1]);
        }


        if($this->allianceCharacters){
            foreach($this->allianceCharacters as $character){
                $characters[] = $character;
            }
        }

        return $characters;
    }

    /**
     * load alliance by Id either from DB or load data from API
     * @param int $id
     * @param int $ttl
     * @param bool $isActive
     * @return bool
     */
    #[\Override]
    public function getById(int $id, int $ttl = self::DEFAULT_SQL_TTL, bool $isActive = true) : bool {
        /**
         * @var AllianceModel $alliance
         */
        $loaded = parent::getById($id, $ttl, $isActive);
        if($this->isOutdated()){
            // request alliance data
            $allianceData = self::getF3()->ccpClient()->send('getAlliance', $id);
            if(!empty($allianceData) && !isset($allianceData['error'])){
                $this->copyfrom($allianceData, ['id', 'name', 'ticker']);
                $this->set('executorCorporationId', ((int)($allianceData['executorCorporationId'] ?? 0)) ?: null);
                $this->save();
            }
        }

        return $loaded;
    }

    /**
     * get the id of the alliance's executor corporation (ESI /alliances/{id}/)
     * -> stored value is refreshed from ESI if it is older than EXECUTOR_TTL
     * -> ESI error: the stored value is used
     * @return int|null null: no executor (e.g. closed alliance) or unknown
     */
    public function getExecutorCorporationId() : ?int {
        if(!$this->valid()){
            return null;
        }

        $f3 = self::getF3();
        $cacheKey = sprintf(self::CACHE_KEY_EXECUTOR, $this->_id);
        if(!$f3->exists($cacheKey)){
            $allianceData = $f3->ccpClient()->send('getAlliance', (int)$this->_id);
            if(!empty($allianceData) && !isset($allianceData['error'])){
                $this->set('executorCorporationId', ((int)($allianceData['executorCorporationId'] ?? 0)) ?: null);
                $this->save();
                $f3->set($cacheKey, true, self::EXECUTOR_TTL);
            }
        }

        return ((int)$this->get('executorCorporationId')) ?: null;
    }

    /**
     * @see parent
     */
    public function filterRel() : void {
        $this->filter('mapAlliances', self::getFilter('active', true), ['order' => 'created']);
    }
}