-- Map owner: fill `map`.`ownerCorporationId` and `map`.`ownerAllianceId` for existing maps.
--
-- Corporation and alliance maps store their owner. Before, the owner was the creator's
-- current corporation or alliance. This script stores that owner once, if the creator's
-- corporation (or alliance) still has access to the map. It changes nothing else, and it
-- leaves owners that are already set alone, so it is safe to run again.
--
-- Run it once after the upgrade, from the pathfinder-containers folder:
--   docker compose exec -T pf-db sh -c 'mariadb -uroot -p"$MYSQL_ROOT_PASSWORD" pathfinder' \
--     < pathfinder/export/sql/migrations/map_owner.sql
-- (use your MYSQL_PF_DB_NAME if it is not "pathfinder")
--
-- The last query lists the maps it could not resolve: no creator, or the creator's
-- corporation (alliance) has no access. Until you set an owner by hand, only SUPER admins
-- can delete those maps or change their sharing. Pick one of the ids in `accessIds`:
--   UPDATE `map` SET `ownerCorporationId` = <corporation id> WHERE `id` = <map id>;
--   UPDATE `map` SET `ownerAllianceId` = <alliance id> WHERE `id` = <map id>;
-- Then clear the cache (/setup "Flush Redis", or restart pf-redis).

-- New columns. /setup "Setup tables" adds the same columns, then "Fix columns/keys" adds
-- their indexes and foreign keys: run both afterwards.
ALTER TABLE `map`
    ADD COLUMN IF NOT EXISTS `ownerCorporationId` int(11) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `ownerAllianceId` int(11) DEFAULT NULL;
ALTER TABLE `alliance`
    ADD COLUMN IF NOT EXISTS `executorCorporationId` int(11) DEFAULT NULL;

-- corporation maps (typeId 3): owner = creator's current corporation, if it has access
UPDATE `map` m
    JOIN `character` c ON c.`id` = m.`createdCharacterId`
    JOIN `corporation_map` cm ON cm.`mapId` = m.`id` AND cm.`corporationId` = c.`corporationId` AND cm.`active` = 1
SET m.`ownerCorporationId` = c.`corporationId`
WHERE m.`typeId` = 3 AND m.`ownerCorporationId` IS NULL;

-- alliance maps (typeId 4): owner = creator's current alliance, if it has access
UPDATE `map` m
    JOIN `character` c ON c.`id` = m.`createdCharacterId`
    JOIN `alliance_map` am ON am.`mapId` = m.`id` AND am.`allianceId` = c.`allianceId` AND am.`active` = 1
SET m.`ownerAllianceId` = c.`allianceId`
WHERE m.`typeId` = 4 AND m.`ownerAllianceId` IS NULL;

-- maps without an owner: set these by hand (see above)
SELECT
    m.`id` AS mapId,
    m.`name` AS mapName,
    IF(m.`typeId` = 3, 'corporation', 'alliance') AS mapType,
    m.`active`,
    c.`name` AS creator,
    IF(c.`id` IS NULL, 'no creator', 'creator''s corporation/alliance has no access') AS reason,
    IF(
        m.`typeId` = 3,
        (SELECT GROUP_CONCAT(cm.`corporationId`) FROM `corporation_map` cm WHERE cm.`mapId` = m.`id` AND cm.`active` = 1),
        (SELECT GROUP_CONCAT(am.`allianceId`) FROM `alliance_map` am WHERE am.`mapId` = m.`id` AND am.`active` = 1)
    ) AS accessIds
FROM `map` m
    LEFT JOIN `character` c ON c.`id` = m.`createdCharacterId`
WHERE (m.`typeId` = 3 AND m.`ownerCorporationId` IS NULL)
   OR (m.`typeId` = 4 AND m.`ownerAllianceId` IS NULL)
ORDER BY m.`id`;
