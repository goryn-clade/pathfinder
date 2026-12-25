<?php
/**
 * Created by PhpStorm.
 * User: Exodus 4D
 * Date: 12.03.2020
 * Time: 19:30
 */

namespace Exodus4D\Pathfinder\Controller\Api\Rest;


use Exodus4D\Pathfinder\Lib\Config;
use Exodus4D\Pathfinder\Model\Pathfinder;

class Map extends AbstractRestController {

    /**
     * error message missing character right for map delete
     */
    const ERROR_MAP_DELETE = 'Character %s does not have sufficient rights for map delete';

    /**
     * error message missing character right (e.g. map_update)
     */
    const ERROR_MAP_RIGHT = 'Character %s does not have sufficient rights for %s';

    /**
     * error message map limit ('max_count') reached for map type
     */
    const ERROR_MAP_COUNT = 'Map limit reached: max %d %s maps. Delete a map first';

    /**
     * error message no corporation/alliance to own a new map of that type
     */
    const ERROR_MAP_OWNER = 'Character %s has no corporation or alliance for this map type';

    /**
     * request keys for map sharing (map_share right)
     */
    const SHARE_KEYS = ['mapCharacters', 'mapCorporations', 'mapAlliances'];

    /**
     * get map settings that are not part of the map data (webhook URLs)
     * -> map settings dialog, map_update right only
     * @param \Base $f3
     * @param       $params
     * @throws \Exception
     */
    public function get(\Base $f3,  array $params) : void {
        $webhookData = [];

        if($mapId = (int)($params['id'] ?? 0)){
            $activeCharacter = $this->getCharacter();

            /**
             * @var Pathfinder\MapModel $map
             */
            $map = Pathfinder\AbstractPathfinderModel::getNew('MapModel');
            $map->getById($mapId);
            if($map->hasAccess($activeCharacter)){
                if(!$activeCharacter->hasMapRight((int)$map->get('typeId', true), 'map_update')){
                    $this->errorRight($f3, 'map_update');
                    return;
                }
                $webhookData = $map->getWebhookData();
            }
        }

        $this->out($webhookData);
    }

    /**
     * @param \Base $f3
     * @param       $test
     * @throws \Exception
     */
    public function put(\Base $f3,  array $test) : void {
        $requestData = self::normalizeRequestType($this->getRequestData($f3));
        $activeCharacter = $this->getCharacter();

        if(!$activeCharacter->hasMapRight(self::getRequestTypeId($requestData), 'map_create')){
            $this->errorRight($f3, 'map_create');
            return;
        }

        /**
         * @var Pathfinder\MapTypeModel $mapType
         */
        $mapType = Pathfinder\AbstractPathfinderModel::getNew('MapTypeModel');
        $mapType->getById(self::getRequestTypeId($requestData));
        if($activeCharacter && !$mapType->dry() && $activeCharacter->getFreeMapSlots($mapType->name) < 1){
            $f3->set('HALT', true);
            $f3->error(403, sprintf(self::ERROR_MAP_COUNT, Config::getMapsDefaultConfig($mapType->name)['max_count'], $mapType->name));
            return;
        }

        /**
         * @var Pathfinder\MapModel $map
         */
        $map = Pathfinder\AbstractPathfinderModel::getNew('MapModel');
        // SQL inserts take the DB column default, which older installs created as 0 -> use the MapModel default
        $map->resetFields(['allowUnknownSystems', 'granularK162']);
        if(!$map = $this->update($map, $requestData, true)){
            $this->errorOwner($f3);
            return;
        }

        $this->out($map->getData());
    }

    /**
     * @param \Base $f3
     * @param       $params
     * @throws \Exception
     */
    public function patch(\Base $f3,  array $params) : void {
        $requestData = self::normalizeRequestType($this->getRequestData($f3));
        $mapData = [];

        if($mapId = (int)$params['id']){
            $activeCharacter = $this->getCharacter();

            /**
             * @var Pathfinder\MapModel $map
             */
            $map = Pathfinder\AbstractPathfinderModel::getNew('MapModel');
            $map->getById($mapId);
            if($map->hasAccess($activeCharacter)){
                $typeId = (int)$map->get('typeId', true);
                // shared map -> only the owner (see MapModel::isOwnedBy()) may change sharing or type
                $isOwner = $map->isOwnedBy($activeCharacter);
                $canUpdate = $activeCharacter->hasMapRight($typeId, 'map_update');
                $canShare = $isOwner && $activeCharacter->hasMapRight($typeId, 'map_share');

                if(!$canUpdate && !$canShare){
                    $this->errorRight($f3, 'map_update');
                    return;
                }

                if(!$canUpdate){
                    // share right only -> drop map settings
                    $requestData = array_intersect_key($requestData, array_flip(self::SHARE_KEYS));
                }

                // type change removes the old corp/alliance access -> needs delete right
                $newTypeId = self::getRequestTypeId($requestData);
                if(
                    $newTypeId && $newTypeId !== $typeId &&
                    (
                        !$isOwner ||
                        !$activeCharacter->hasMapRight($typeId, 'map_delete') ||
                        !$activeCharacter->hasMapRight($newTypeId, 'map_update')
                    )
                ){
                    $this->errorRight($f3, 'map type change');
                    return;
                }

                if(!$map = $this->update($map, $requestData, $canShare)){
                    $this->errorOwner($f3);
                    return;
                }
                $mapData = $map->getData(true);
            }
        }

        $this->out($mapData);
    }

    /**
     * @param \Base $f3
     * @param       $params
     * @throws \Exception
     */
    public function delete(\Base $f3,  array $params) : void {
        $deletedMapIds = [];

        if($mapId = (int)$params['id']){
            $activeCharacter = $this->getCharacter();

            /**
             * @var Pathfinder\MapModel $map
             */
            $map = Pathfinder\AbstractPathfinderModel::getNew('MapModel');
            $map->getById($mapId);

            if($map->hasAccess($activeCharacter)){
                // only the owner (see MapModel::isOwnedBy()) may delete -> shared parties may not
                // check if character has delete right for map type
                if(
                    $map->isOwnedBy($activeCharacter) &&
                    $activeCharacter->hasMapRight((int)$map->get('typeId', true), 'map_delete')
                ){
                    $map->setActive(false);
                    $map->save($activeCharacter);
                    $deletedMapIds[] = $mapId;
                    // broadcast map delete
                    $this->broadcastMapDeleted($mapId);
                }else{
                    $f3->set('HALT', true);
                    $f3->error(401, sprintf(self::ERROR_MAP_DELETE, $activeCharacter->name));
                }
            }
        }

        $this->out($deletedMapIds);
    }

    /**
     * @param Pathfinder\MapModel $map
     * @param array<string, mixed>               $mapData
     * @return Pathfinder\MapModel|null null if nothing was saved (no owner for the new map type)
     * @throws \Exception
     */
    private function update(Pathfinder\MapModel $map,  $mapData, bool $canShare) : ?Pathfinder\MapModel {
        $activeCharacter = $this->getCharacter();

        $isNew = $map->dry();

        // new map or type change -> the character's own corp/alliance gets access -> it must exist
        // -> checked before setData(), so a refused map is never changed
        $newTypeId = (int)($mapData['typeId'] ?? 0);
        if(
            ($isNew || ($newTypeId && $newTypeId !== (int)$map->get('typeId', true))) &&
            !$activeCharacter?->getMapOwner($newTypeId)
        ){
            return null;
        }

        $map->setData($mapData);
        $typeChange = $map->changed('typeId');
        if($isNew || $typeChange){
            // the character's own corp/alliance owns the map from now on (checked above)
            $map->setOwner($activeCharacter?->getMapOwner((int)$map->get('typeId', true)));
        }
        $map->save($activeCharacter);

        // no stored owner (map from before owners were stored) and the character has no access of its own
        // (e.g. a SUPER admin from another corp) -> leave access unchanged, the character's corp/alliance must not become primary
        $keepAccess = !$isNew && !$typeChange && !$map->isPrivate() && !$map->getOwner() &&
            !($activeCharacter && $map->hasAccess($activeCharacter));

        // access ids for $setMapAccess(): new map or type change -> owner only,
        // no share right or no share data sent -> null (access unchanged)
        $getAccessIds = function(Pathfinder\AbstractPathfinderModel $primaryModel, string $key) use ($isNew, $typeChange, $canShare, $keepAccess, $mapData) : ?array {
            if($isNew || $typeChange){
                return [$primaryModel->_id];
            }
            return ($canShare && !$keepAccess) ? ($mapData[$key] ?? null) : null;
        };

        // save global map access. Depends on map "type" --------------------------------------------------------------
        /**
         * @param Pathfinder\AbstractPathfinderModel $primaryModel
         * @param array|null                         $modelIds
         * @param int                                $maxShared
         * @return int
         */
        $setMapAccess = function(Pathfinder\AbstractPathfinderModel &$primaryModel, ?array $modelIds = [], int $maxShared = 3) use (&$map) : int {
            $added = 0;
            $deleted = 0;
            if(is_array($modelIds)){
                // remove primaryModel id (-> re-add later)
                $modelIds = array_diff(array_map(intval(...), $modelIds), [$primaryModel->_id]);

                // avoid abuse -> respect share limits (-1 is because the primaryModel has also access)
                $modelIds = array_slice($modelIds, 0, max($maxShared - 1, 0));

                // add the primaryModel id back (again)
                $modelIds[] = $primaryModel->_id;

                // clear map access for entities that do not match the map "mapType"
                $deleted += $map->clearAccessByType();

                $compare = $map->compareAccess($modelIds);

                foreach((array)($compare['old'] ?? []) as $modelId) {
                    $deleted += $map->removeFromAccess($modelId);
                }

                $modelClass = (new \ReflectionClass($primaryModel))->getShortName();
                $tempModel = Pathfinder\AbstractPathfinderModel::getNew($modelClass);
                foreach((array)($compare['new'] ?? []) as $modelId) {
                    $tempModel->getById($modelId);
                    if(
                        $tempModel->valid() &&
                        (
                            $modelId == $primaryModel->_id ||   // primary model has always access (regardless of "shared" value)
                            $tempModel->shared == 1             // check if map shared is enabled
                        )
                    ){
                        $added += (int)$map->setAccess($tempModel);
                    }

                    $tempModel->reset();
                }
            }
            return $added + $deleted;
        };

        $accessChangeCount = 0;
        $mapDefaultConf = Config::getMapsDefaultConfig();
        if($map->isPrivate()){
            $accessChangeCount = $setMapAccess(
                $activeCharacter,
                $getAccessIds($activeCharacter, 'mapCharacters'),
                (int)$mapDefaultConf['private']['max_shared']
            );
        }elseif($map->isCorporation()){
            // the owner keeps access, also when a SUPER admin from another corp changes the sharing
            if($corporation = ($map->getOwner() ?? $activeCharacter->getCorporation())){
                $accessChangeCount = $setMapAccess(
                    $corporation,
                    $getAccessIds($corporation, 'mapCorporations'),
                    (int)$mapDefaultConf['corporation']['max_shared']
                );
            }
        }elseif($map->isAlliance()){
            if($alliance = ($map->getOwner() ?? $activeCharacter->getAlliance())){
                $accessChangeCount = $setMapAccess(
                    $alliance,
                    $getAccessIds($alliance, 'mapAlliances'),
                    (int)$mapDefaultConf['alliance']['max_shared']
                );
            }
        }

        if($accessChangeCount){
            $map->touch('updated');
            $map->save($activeCharacter);
        }

        // reload the same map model (refresh)
        // this makes sure all data is up2date
        $map->getById($map->_id, 0);

        // broadcast map Access -> and send map Data
        $this->broadcastMapAccess($map);

        return $map;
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
     * broadcast map delete information to clients
     * @param int $mapId
     */
    private function broadcastMapDeleted(int $mapId): void{
        $this->getF3()->webSocket()->write('mapDeleted', $mapId);
    }

    /**
     * send 401 for a missing map right
     * @param \Base  $f3
     * @param string $right
     */
    protected function errorRight(\Base $f3, string $right) : void {
        $f3->set('HALT', true);
        $f3->error(401, sprintf(self::ERROR_MAP_RIGHT, $this->getCharacter()->name, $right));
    }

    /**
     * send 403 when the character has no corporation/alliance to own a new map of that type
     * @param \Base $f3
     */
    protected function errorOwner(\Base $f3) : void {
        $f3->set('HALT', true);
        $f3->error(403, sprintf(self::ERROR_MAP_OWNER, $this->getCharacter()?->name));
    }

    /**
     * keep exactly one map type key in request data, so the type that is checked is the type that is saved
     * -> MapModel::setData() reads both 'type' and 'typeId', the last one wins
     * @param array<string, mixed> $requestData
     * @return array<string, mixed>
     */
    protected static function normalizeRequestType(array $requestData) : array {
        $typeId = self::getRequestTypeId($requestData);
        unset($requestData['type'], $requestData['typeId']);
        if($typeId){
            $requestData['typeId'] = $typeId;
        }
        return $requestData;
    }

    /**
     * get map type id from request data ('typeId' from form, or 'type' => ['id' => …])
     * @param array<string, mixed> $requestData
     * @return int
     */
    protected static function getRequestTypeId(array $requestData) : int {
        if(isset($requestData['type']['id'])){
            return (int)$requestData['type']['id'];
        }
        return is_array($requestData['typeId'] ?? null) ? 0 : (int)($requestData['typeId'] ?? 0);
    }
}
