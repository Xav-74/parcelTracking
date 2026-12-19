<?php
/* This file is part of Jeedom.
*
* Jeedom is free software: you can redistribute it and/or modify
* it under the terms of the GNU General Public License as published by
* the Free Software Foundation, either version 3 of the License, or
* (at your option) any later version.
*
* Jeedom is distributed in the hope that it will be useful,
* but WITHOUT ANY WARRANTY; without even the implied warranty of
* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
* GNU General Public License for more details.
*
* You should have received a copy of the GNU General Public License
* along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
*/

/* * ***************************Includes********************************* */
require_once __DIR__  . '/../../../../core/php/core.inc.php';

if (!class_exists('parcelTracking_UserAPI')) {
    require_once __DIR__ . '/../../3rdparty/parcelTracking_UserAPI.php';
}
if (!class_exists('parcelTracking_Ship24API')) {
    require_once __DIR__ . '/../../3rdparty/parcelTracking_Ship24API.php';
}


class parcelTracking extends eqLogic {

    /*     * *************************Attributs****************************** */

    public static $_widgetPossibility = array('custom' => true);
  
    /* Permet de crypter/décrypter automatiquement des champs de configuration du plugin*/
    public static $_encryptConfigKey = array('password', 'session', 'ship24ApiKey');
    
    private static $_parcelsData = null;
    private static $_carriers = null;
    private static $_carrierCountries = null;
    private static $_refreshAllInProgress = false;                                    // refreshAll en cours : widget global rafraîchi une seule fois, à la fin


    /*     * ***********************Methode static*************************** */

    public static function cron10() {

        if ( date('Gi') == 0 ) return;                                                  // A 0h00 pas de refresh car cronDaily
        log::add('parcelTracking', 'debug', 'Cron10');
        self::refreshAll();
    }

    public static function cronDaily() {
        
        log::add('parcelTracking', 'debug', 'CronDaily');
        log::add('parcelTracking', 'debug', '┌─Command execution : archive and remove parcels');
        $nbDays = config::byKey('nbDays', 'parcelTracking');
        $archiveDays = 15;                                                              // 17Track arrête le suivi 15 jours après la livraison

        foreach (eqLogic::byType('parcelTracking', true) as $parcelTracking) {
            if ( $parcelTracking->getConfiguration('eqLogicType') != 'global') {
                log::add('parcelTracking', 'debug', '| --> Parcel '.$parcelTracking->getName().' with trackingId '.$parcelTracking->getLogicalId());
                $days = $parcelTracking->getDaysDifference($parcelTracking->getCmd('info', 'deliveryDate')->execCmd());

                // Le compte 17Track est limité à 40 colis actifs : archivage après livraison, même si l'équipement est conservé
                if ( $days >= $archiveDays && $parcelTracking->getConfiguration('archived') != 1 ) {
                    $parcelTracking->archiveParcel();
                }

                if ( $nbDays != null && $days >= $nbDays ) {
                    $parcelTracking->removeParcel($parcelTracking->getId());            // preRemove() archive le colis s'il ne l'est pas déjà
                }
                else { log::add('parcelTracking', 'debug', '| Parcel not removed'); }
            }
        }
        log::add('parcelTracking', 'debug', '└─End of archive and remove parcels');

        // Refresh carriers lists (17Track, then Ship24 and mapping)
        self::refreshCarriersList();

        // Refresh 17Track account counter
        self::refreshQuota();

        // Refresh Ship24 counter
        self::refreshShip24Quota();
    }
 
    public static function getConfigForCommunity() {
    
		$CommunityInfo = "```\n";
        if ( !empty(config::byKey('email', 'parcelTracking')) ) { $CommunityInfo = $CommunityInfo . '17Track account present' . "\n"; }
        else { $CommunityInfo = $CommunityInfo . '17Track account missing' . "\n"; }
        if ( !empty(config::byKey('password', 'parcelTracking')) ) { $CommunityInfo = $CommunityInfo . 'Password present' . "\n"; }
        else { $CommunityInfo = $CommunityInfo . 'Password missing' . "\n"; }
        if ( !empty(config::byKey('session', 'parcelTracking')) ) { $CommunityInfo = $CommunityInfo . 'Session stored' . "\n"; }
        else { $CommunityInfo = $CommunityInfo . 'No session stored' . "\n"; }
        if ( !empty(config::byKey('ship24ApiKey', 'parcelTracking')) ) { $CommunityInfo = $CommunityInfo . 'Ship24 API key present (quota : ' . config::byKey('ship24Quota', 'parcelTracking') . ')' . "\n"; }
        else { $CommunityInfo = $CommunityInfo . 'No Ship24 API key' . "\n"; }
        $CommunityInfo = $CommunityInfo . 'Default object : ' . config::byKey('defaultObject', 'parcelTracking') . "\n";
        $CommunityInfo = $CommunityInfo . 'Days : ' . config::byKey('nbDays', 'parcelTracking') . "\n";
        $CommunityInfo = $CommunityInfo . 'Notifications cmdId : ' . config::byKey('cmdNotifications', 'parcelTracking') . "\n";
        $CommunityInfo = $CommunityInfo . 'Notifications format : ' . config::byKey('formatNotifications', 'parcelTracking') . "\n";
        $CommunityInfo = $CommunityInfo . 'Notifications scenarioId : ' . config::byKey('scenarioNotifications', 'parcelTracking') . "\n";
        $CommunityInfo = $CommunityInfo . 'Notifications tags : ' . config::byKey('formatTags', 'parcelTracking') . "\n";
        $CommunityInfo = $CommunityInfo . 'Default widget : ' . config::byKey('defaultWidget', 'parcelTracking') . "\n";
		$CommunityInfo = $CommunityInfo . "```";
		return $CommunityInfo;
    }

    public static function getparcelTrackingEqLogic($trackingId) {

		$eqLogic = null;
        foreach ( eqLogic::byTypeAndSearhConfiguration('parcelTracking', 'trackingId') as $parcelTracking ) {
			if ( $parcelTracking->getConfiguration('trackingId') == $trackingId ) {
				$eqLogic = $parcelTracking;
				break;
			}
		}
		return $eqLogic;
	}

    public static function getDaysDifference($deliveryDate) {
        
        if ( is_int(strtotime($deliveryDate)) ) {
            $date = new \DateTime($deliveryDate);
            $today = new \DateTime();
            $interval = $date->diff($today);
            log::add('parcelTracking', 'debug', '| Result getDaysDifference() - Interval : '.$interval->days.' days');
            return $interval->days;
        }
        else { 
            log::add('parcelTracking', 'debug', '| Result getDaysDifference() - Unknown delivery date');
            return 0;
        }
    }

    /* Applique la visibilité des équipements selon le choix du widget (all, one, plus, none) */
    public static function setIsVisibleEqlogics($mode) {

        if ( $mode == '' ) { $mode = 'all'; }
        foreach (eqLogic::byType('parcelTracking', true) as $parcelTracking) {
            $isGlobal = ( $parcelTracking->getConfiguration('eqLogicType') == 'global' );
            if ( $mode == 'one' || $mode == 'none' ) { $visible = $isGlobal ? 1 : 0; }
            else if ( $mode == 'all' ) { $visible = $isGlobal ? 0 : 1; }
            else { $visible = 1; }                                                          // plus : widgets par colis + widget global

            if ( $parcelTracking->getIsVisible() != $visible ) {
                $parcelTracking->setIsVisible($visible);
                $parcelTracking->save(true);
            }
        }
    }

    /* Appelée par Jeedom à l'enregistrement du choix du widget dans la configuration du plugin */
    public static function postConfig_defaultWidget($value) {

        log::add('parcelTracking', 'debug', '┌─Command execution : apply widget mode ('.$value.')');
        self::setIsVisibleEqlogics($value);
        foreach (eqLogic::byType('parcelTracking', true) as $parcelTracking) {
            $parcelTracking->refreshWidget();
        }
        log::add('parcelTracking', 'debug', '└─End of apply widget mode');
    }

    public static function buidListWidget() {

        $list = array();
        $totalParcels = count(eqLogic::byType('parcelTracking', true));
        $list = [ 
            'totalParcels' => $totalParcels,
            'parcels' => []
        ];
        foreach (eqLogic::byType('parcelTracking', true) as $parcelTracking) {
            if ( $parcelTracking->getConfiguration('eqLogicType') != 'global') {
                $lastState = json_decode($parcelTracking->getParcelCmdValue('states'), true);
                $hasState = ( is_array($lastState) && isset($lastState['states'][0]) );
                $list['parcels'][] = [ 
                    'id' => $parcelTracking->getId(),
                    'trackingId' => $parcelTracking->getConfiguration('trackingId'),
                    'name' => $parcelTracking->getName(),
                    'status' => $parcelTracking->getParcelCmdValue('status'),
                    'carrier' => $parcelTracking->getParcelCmdValue('carrier'),
                    'lastEvent' => $parcelTracking->getParcelCmdValue('lastEvent'),
                    'lastDate' => $hasState ? $lastState['states'][0]['date'] : '',
                    'lastTime'=> $hasState ? $lastState['states'][0]['time'] : '',
                    'lastLocation' => $hasState ? $lastState['states'][0]['location'] : '',
                    'lastState' => $hasState ? $lastState['states'][0]['status'] : '',
                    'source' => $parcelTracking->getParcelCmdValue('source')
                ];
            }
        }
        return json_encode($list);   
    }

    /* Valeur d'une commande info ('' si la commande n'existe pas) */
    public function getParcelCmdValue($logicalId) {

        $cmd = $this->getCmd('info', $logicalId);
        if ( !is_object($cmd) ) { return ''; }
        return $cmd->execCmd();
    }

    public static function buildNotifications($name, $trackingId, $carrier, $status, $lastState, $lastDate, $lastTime, $lastLocation, $url) {

        $formatNotifications = config::byKey('formatNotifications', 'parcelTracking');
        
        if ( !$formatNotifications ) {
            $formatNotifications = $lastState;
        }
        else {
            $formatNotifications = str_replace("#name#", $name, $formatNotifications);
            $formatNotifications = str_replace("#trackingId#", $trackingId, $formatNotifications);
            $formatNotifications = str_replace("#carrier#", $carrier, $formatNotifications);
            $formatNotifications = str_replace("#status#", $status, $formatNotifications);
            $formatNotifications = str_replace("#lastState#", $lastState, $formatNotifications);
            $formatNotifications = str_replace("#date#", $lastDate, $formatNotifications);
            $formatNotifications = str_replace("#time#", $lastTime, $formatNotifications);
            $formatNotifications = str_replace("#location#", $lastLocation, $formatNotifications);
            $formatNotifications = str_replace("#url#", $url, $formatNotifications);
        }
        return $formatNotifications;
    }

    public static function buildTags($name, $object, $trackingId, $carrier, $status, $lastState, $lastDate, $lastTime, $lastLocation, $url) {

        $formatTags = config::byKey('formatTags', 'parcelTracking');
        $tags = arg2array($formatTags);
        $tags = str_replace("#name#", $name, $tags);
        $tags = str_replace("#object#", $object, $tags);
        $tags = str_replace("#trackingId#", $trackingId, $tags);
        $tags = str_replace("#carrier#", $carrier, $tags);
        $tags = str_replace("#status#", $status, $tags);
        $tags = str_replace("#lastState#", $lastState, $tags);
        $tags = str_replace("#date#", $lastDate, $tags);
        $tags = str_replace("#time#", $lastTime, $tags);
        $tags = str_replace("#location#", $lastLocation, $tags);
        $tags = str_replace("#url#", $url, $tags);
        return $tags;
    }

    private static function getUserAPI() {

        $email = config::byKey('email', 'parcelTracking');
        $password = config::byKey('password', 'parcelTracking');
        $session = config::byKey('session', 'parcelTracking');
        if ( empty($email) || empty($password) ) {
            log::add('parcelTracking', 'debug', '| 17Track account credentials missed');
            throw new Exception('17Track account credentials missed');
        }
        return new parcelTracking_UserAPI($email, $password, $session);
    }

    private static function saveSession($myAccount) {

        $cookies = $myAccount->getCookies();
        if ( $cookies != config::byKey('session', 'parcelTracking') ) {
            config::save('session', $cookies, 'parcelTracking');
            log::add('parcelTracking', 'debug', '| Session cookies updated');
        }
    }

    /* Liste des colis du compte*/
    public static function getParcelsList($force = false) {

        if ( self::$_parcelsData !== null && !$force ) { return self::$_parcelsData; }

        $myAccount = self::getUserAPI();
        $parcelsData = [];
        $page = 1;
        $maxPages = 10;
        do {
            $result = $myAccount->getParcels($page);
            $response = json_decode($result->body, true);
            $rows = ( isset($response['Json']) && is_array($response['Json']) ) ? $response['Json'] : [];
            foreach ($rows as $row) {
                if ( isset($row['FTrackNo']) ) { $parcelsData[strtoupper($row['FTrackNo'])] = $row; }
            }
            $total = isset($response['pageInfo']['TotalCount']) ? (int)$response['pageInfo']['TotalCount'] : 0;
            $page++;
        } while ( count($rows) >= parcelTracking_UserAPI::PARCELS_PER_PAGE && count($parcelsData) < $total && $page <= $maxPages );
        self::saveSession($myAccount);

        // Mise à jour quota
        if ( isset($response['pageInfo']['TotalCount']) ) {
            $quota = explode(' / ', config::byKey('quota', 'parcelTracking'));
            $capacity = isset($quota[1]) ? $quota[1] : 40;
            $newQuota = $total.' / '.$capacity;
            if ( $newQuota != config::byKey('quota', 'parcelTracking') ) { config::save('quota', $newQuota, 'parcelTracking'); }
        }

        log::add('parcelTracking', 'debug', '| Result getParcelsList() : '.count($parcelsData).' parcel(s) in the 17Track account');
        self::$_parcelsData = $parcelsData;
        return $parcelsData;
    }

    public static function findParcel($trackingId, $force = false) {

        $parcelsData = self::getParcelsList($force);
        $trackingId = strtoupper(trim($trackingId));
        return isset($parcelsData[$trackingId]) ? $parcelsData[$trackingId] : null;
    }

    /* Identifiant interne du colis (FTrackInfoId) */
    public static function getTrackInfoId($eqLogic, $store = true) {

        $trackInfoId = $eqLogic->getConfiguration('trackInfoId');
        if ( !empty($trackInfoId) ) { return $trackInfoId; }

        $parcelData = self::findParcel($eqLogic->getConfiguration('trackingId'));
        if ( $parcelData === null || empty($parcelData['FTrackInfoId']) ) { return ''; }

        if ( $store ) {
            $eqLogic->setConfiguration('trackInfoId', $parcelData['FTrackInfoId']);
            $eqLogic->save(true);
        }
        return $parcelData['FTrackInfoId'];
    }

    /* Charge apicarrier.all.json */
    private static function loadCarriers() {

        if ( self::$_carriers !== null ) { return; }
        self::$_carriers = [];
        self::$_carrierCountries = [];

        $content = @file_get_contents(__DIR__ . '/../../data/apicarrier.all.json');
        $data = ( $content !== false ) ? json_decode($content, true) : null;
        if ( !is_array($data) ) {
            log::add('parcelTracking', 'debug', '| Result loadCarriers() - Unable to read apicarrier.all.json');
            return;
        }
        foreach ($data as $carrier) {
            if ( isset($carrier['key']) && isset($carrier['_name']) ) { self::$_carriers[$carrier['key']] = $carrier['_name']; }
            if ( isset($carrier['key']) && !empty($carrier['_country_iso']) ) { self::$_carrierCountries[$carrier['key']] = $carrier['_country_iso']; }
        }
    }

    public static function getCarrierName($key) {

        self::loadCarriers();
        return ( !empty($key) && isset(self::$_carriers[$key]) ) ? self::$_carriers[$key] : __('Indisponible', __FILE__);
    }

    /* Pays d'un transporteur ('' si inconnu) */
    public static function getCarrierCountry($key) {

        self::loadCarriers();
        return ( !empty($key) && isset(self::$_carrierCountries[$key]) ) ? self::$_carrierCountries[$key] : '';
    }

    /* Charge additional_parameters.json : transporteurs demandant un paramètre additionnel non transmissible via le compte 17Track
    *  [ clé du transporteur => [ paramètres attendus (postal_code, phone_number_last_4, ship_date...) ] ] */
    public static function getCarriersWithParameters() {

        $carriers = [];
        $content = @file_get_contents(__DIR__ . '/../../data/additional_parameters.json');
        $data = ( $content !== false ) ? json_decode($content, true) : null;
        if ( !is_array($data) ) {
            log::add('parcelTracking', 'debug', '| Result getCarriersWithParameters() - Unable to read additional_parameters.json');
            return $carriers;
        }
        foreach ($data as $carrier) {
            if ( !isset($carrier['key']) || empty($carrier['parameters']) || !is_array($carrier['parameters']) ) { continue; }
            $carriers[$carrier['key']] = [];
            foreach ($carrier['parameters'] as $parameter) {
                if ( isset($parameter['paramKey']) ) { $carriers[$carrier['key']][] = $parameter['paramKey']; }
            }
        }
        return $carriers;
    }


    /*     * ***************************Ship24****************************** */

    /* Client Ship24 (null si aucune clé API n'est renseignée) */
    private static function getShip24API() {

        $apiKey = config::byKey('ship24ApiKey', 'parcelTracking');
        if ( empty($apiKey) ) { return null; }
        return new parcelTracking_Ship24API($apiKey);
    }

    /* Colis suivi via Ship24 : transporteur demandant un code postal (seul paramètre accepté par Ship24), clé API Ship24 et code postal renseignés
    *  Les transporteurs demandant un autre paramètre (téléphone, date d'expédition...) restent suivis via 17Track */
    public static function useShip24($eqLogic) {

        if ( empty(config::byKey('ship24ApiKey', 'parcelTracking')) ) { return false; }
        if ( trim($eqLogic->getConfiguration('postalCode')) == '' ) { return false; }
        $carriersWithParameters = self::getCarriersWithParameters();
        $carrier = $eqLogic->getConfiguration('carrier');
        return ( isset($carriersWithParameters[$carrier]) && in_array('postal_code', $carriersWithParameters[$carrier]) );
    }

    /* Quota de l'offre Ship24 (null si indisponible) */
    private static function parseShip24Quota($result) {

        $response = json_decode($result->body, true);
        if ( !isset($response['data']['quotas'][0]['quota']['limit']) ) { return null; }
        return [
            'used' => isset($response['data']['quotas'][0]['quota']['used']) ? (int)$response['data']['quotas'][0]['quota']['used'] : 0,
            'limit' => (int)$response['data']['quotas'][0]['quota']['limit']
        ];
    }

    /* Teste la clé API Ship24 et récupère le quota de l'offre */
    public static function testShip24($apiKey)
    {
        log::add('parcelTracking', 'debug', '┌─Command execution : testShip24');
        $myShip24 = new parcelTracking_Ship24API($apiKey);
        $result = $myShip24->getQuota();
        $quota = self::parseShip24Quota($result);
        if ( $quota === null ) {
            log::add('parcelTracking', 'debug', '└─End of testShip24 : invalid API key or no active Tracking API plan ['.$result->httpCode.']');
            return [ 'success' => false ];
        }
        config::save('ship24Quota', $quota['used'].' / '.$quota['limit'], 'parcelTracking');
        log::add('parcelTracking', 'debug', '└─End of testShip24 : ['.$result->httpCode.']');
        self::refreshShip24Couriers($apiKey);
        return [ 'success' => true, 'used' => $quota['used'], 'limit' => $quota['limit'] ];
    }

    /* Met à jour le compteur "colis utilisés / quota" de l'offre Ship24 (paramètre ship24Quota) */
    public static function refreshShip24Quota()
    {
        $myShip24 = self::getShip24API();
        if ( $myShip24 === null ) { return; }

        log::add('parcelTracking', 'debug', '┌─Command execution : refreshShip24Quota');
        try {
            $quota = self::parseShip24Quota($myShip24->getQuota());
            if ( $quota !== null ) {
                config::save('ship24Quota', $quota['used'].' / '.$quota['limit'], 'parcelTracking');
                log::add('parcelTracking', 'debug', '| Quota : '.$quota['used'].' / '.$quota['limit']);
                log::add('parcelTracking', 'debug', '└─End of refreshShip24Quota');
            }
            else { log::add('parcelTracking', 'debug', '└─End of refreshShip24Quota : counter unavailable'); }
        } catch (Exception $e) {
            log::add('parcelTracking', 'debug', '└─Unable to refresh the Ship24 counter : '.$e->getMessage());
        }
    }

    /* Sauvegarde de la configuration : chargement des listes de transporteurs si un des fichiers manque
    *  Déclenché par la clé Ship24, enregistrée après les paramètres 17Track (les fichiers Ship24 ne sont attendus qu'avec une clé) */
    public static function postConfig_ship24ApiKey($value)
    {
        $files = [ 'apicarrier.all.json', 'additional_parameters.json' ];
        if ( config::byKey('ship24ApiKey', 'parcelTracking') != '' ) {
            $files[] = 'ship24_couriers.json';
            $files[] = 'ship24_mapping.json';
        }
        foreach ($files as $file) {
            if ( !file_exists(__DIR__ . '/../../data/' . $file) ) {
                log::add('parcelTracking', 'debug', 'Plugin configuration saved : '.$file.' missing, carriers lists download');
                self::refreshCarriersList();
                return;
            }
        }
    }

    /* Nombre de transporteurs Ship24, de correspondances et date de mise à jour (null si la liste n'a jamais été chargée) */
    public static function getShip24CouriersInfo()
    {
        $file = __DIR__ . '/../../data/ship24_couriers.json';
        if ( !is_readable($file) ) { return null; }
        $couriers = json_decode(file_get_contents($file), true);
        $mapping = @json_decode(@file_get_contents(__DIR__ . '/../../data/ship24_mapping.json'), true);
        return [
            'count' => is_array($couriers) ? count($couriers) : 0,
            'mapped' => is_array($mapping) ? count($mapping) : 0,
            'timestamp' => date('d-m-Y H:i', filemtime($file))
        ];
    }

    /* Télécharge la liste des transporteurs Ship24 (data/ship24_couriers.json) et calcule les correspondances avec 17Track (data/ship24_mapping.json)
    *  $apiKey : clé à utiliser (bouton de la configuration avant sauvegarde), sinon clé enregistrée */
    public static function refreshShip24Couriers($apiKey = '')
    {
        $myShip24 = ( $apiKey != '' ) ? new parcelTracking_Ship24API($apiKey) : self::getShip24API();
        if ( $myShip24 === null ) { return [ 'success' => false ]; }

        log::add('parcelTracking', 'debug', '┌─Command execution : refreshShip24Couriers');
        try {
            $result = $myShip24->getCouriers();
            $response = json_decode($result->body, true);
            if ( !isset($response['data']['couriers']) || !is_array($response['data']['couriers']) || count($response['data']['couriers']) == 0 ) {
                log::add('parcelTracking', 'debug', '└─End of refreshShip24Couriers : couriers list unavailable ['.$result->httpCode.']');
                return [ 'success' => false ];
            }

            $couriers = [];
            foreach ($response['data']['couriers'] as $courier) {
                if ( empty($courier['courierCode']) || !empty($courier['isDeprecated']) ) { continue; }
                $couriers[] = [
                    'courierCode' => $courier['courierCode'],
                    'courierName' => isset($courier['courierName']) ? $courier['courierName'] : '',
                    'website' => isset($courier['website']) ? $courier['website'] : '',
                    'countryCode' => isset($courier['countryCode']) ? $courier['countryCode'] : ''
                ];
            }
            if ( file_put_contents(__DIR__ . '/../../data/ship24_couriers.json', json_encode($couriers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false ) {
                log::add('parcelTracking', 'debug', '| Result refreshShip24Couriers() - Unable to write ship24_couriers.json');
            }
            log::add('parcelTracking', 'debug', '| Ship24 couriers : '.count($couriers));

            self::buildShip24Mapping($couriers);
            log::add('parcelTracking', 'debug', '└─End of refreshShip24Couriers');
            $info = self::getShip24CouriersInfo();
            return ( $info !== null ) ? array_merge([ 'success' => true ], $info) : [ 'success' => false ];
        } catch (Exception $e) {
            log::add('parcelTracking', 'debug', '└─Unable to refresh the Ship24 couriers list : '.$e->getMessage());
            return [ 'success' => false ];
        }
    }

    /* Correspondances transporteurs 17Track à paramètre additionnel -> courierCode Ship24 */
    private static function buildShip24Mapping($couriers)
    {
        $content = @file_get_contents(__DIR__ . '/../../data/apicarrier.all.json');
        $carriers = ( $content !== false ) ? json_decode($content, true) : null;
        if ( !is_array($carriers) ) {
            log::add('parcelTracking', 'debug', '| Result buildShip24Mapping() - Unable to read apicarrier.all.json');
            return;
        }

        $carriersWithParameters = self::getCarriersWithParameters();
        $mapping = [];
        $counters = [ 'domain' => 0, 'brand' => 0, 'name' => 0, 'none' => 0 ];
        foreach ($carriers as $carrier) {
            if ( !isset($carrier['key']) || !isset($carriersWithParameters[$carrier['key']]) ) { continue; }
            $match = parcelTracking_Ship24API::matchCourier(
                isset($carrier['_name']) ? $carrier['_name'] : '',
                isset($carrier['_url']) ? $carrier['_url'] : '',
                isset($carrier['_country_iso']) ? $carrier['_country_iso'] : '',
                $couriers
            );
            if ( $match === null ) {
                $counters['none']++;
                continue;
            }
            $mapping[$carrier['key']] = $match;
            $counters[$match['method']]++;
        }

        if ( file_put_contents(__DIR__ . '/../../data/ship24_mapping.json', json_encode($mapping, JSON_UNESCAPED_SLASHES)) === false ) {
            log::add('parcelTracking', 'debug', '| Result buildShip24Mapping() - Unable to write ship24_mapping.json');
            return;
        }
        log::add('parcelTracking', 'debug', '| Ship24 mapping : '.count($mapping).' carriers (domain '.$counters['domain'].', brand '.$counters['brand'].', name '.$counters['name'].') - '.$counters['none'].' left to Ship24 auto-detection');
    }

    /* courierCode Ship24 d'un transporteur 17Track : correspondance manuelle, puis automatique, sinon détection par Ship24 */
    private static function getShip24CourierCode($carrierKey)
    {
        $courierCode = parcelTracking_Ship24API::getCourierCode($carrierKey);
        if ( $courierCode != '' ) { return [ 'code' => $courierCode, 'method' => 'manual' ]; }

        $content = @file_get_contents(__DIR__ . '/../../data/ship24_mapping.json');
        $mapping = ( $content !== false ) ? json_decode($content, true) : null;
        if ( is_array($mapping) && isset($mapping[$carrierKey]['code']) ) { return $mapping[$carrierKey]; }

        return [ 'code' => '', 'method' => 'auto-detection' ];
    }

    /* Création du suivi Ship24 avec le code postal (consomme 1 colis du quota, sauf si le même suivi existe déjà) */
    public static function registerShip24Parcel($eqLogic)
    {
        log::add('parcelTracking', 'debug', '┌─Command execution : registerShip24Parcel');

        $trackingId = strtoupper(trim($eqLogic->getConfiguration('trackingId')));
        $carrier = $eqLogic->getConfiguration('carrier');
        $courier = self::getShip24CourierCode($carrier);
        $courierCode = $courier['code'];
        $countryCode = self::getCarrierCountry($carrier);
        log::add('parcelTracking', 'debug', '| Parcel trackingId : '.$trackingId.' - courier : '.( $courierCode != '' ? $courierCode.' ('.$courier['method'].')' : 'auto-detection' ).' - destination country : '.( $countryCode != '' ? $countryCode : 'none' ));

        $myShip24 = self::getShip24API();
        if ( $myShip24 === null ) {
            log::add('parcelTracking', 'debug', '└─End of Ship24 parcel registration : Ship24 API key missing');
            return [ 'Code' => 'ship24_api_key_missing' ];
        }

        $result = $myShip24->trackParcel($trackingId, $courierCode, trim($eqLogic->getConfiguration('postalCode')), $countryCode);
        $response = json_decode($result->body, true);
        $tracking = isset($response['data']['trackings'][0]) ? $response['data']['trackings'][0] : null;

        if ( $tracking === null || empty($tracking['tracker']['trackerId']) ) {
            $code = isset($response['errors'][0]['code']) ? $response['errors'][0]['code'] : $result->httpCode;
            if ( $code == 'quota_limit_reached' ) { log::add('parcelTracking', 'debug', '| Ship24 quota reached : parcel '.$trackingId.' not registered on Ship24'); }
            log::add('parcelTracking', 'debug', '└─End of Ship24 parcel registration : failed ('.$code.')');
            return [ 'Code' => $code ];
        }

        // Colis auparavant enregistré sur 17Track : archivé pour libérer une place du compte
        $trackInfoId = $eqLogic->getConfiguration('trackInfoId');
        if ( $eqLogic->getConfiguration('source') != 'ship24' && $trackInfoId != '' ) {
            try {
                $myAccount = self::getUserAPI();
                $myAccount->archiveTrackingId($trackInfoId);
                self::saveSession($myAccount);
                log::add('parcelTracking', 'debug', '| Parcel archived on 17Track : now tracked via Ship24');
            } catch (Exception $e) {
                log::add('parcelTracking', 'debug', '| Unable to archive the parcel on 17Track : '.$e->getMessage());
            }
            $eqLogic->setConfiguration('trackInfoId', '');
        }

        $eqLogic->setConfiguration('source', 'ship24');
        $eqLogic->setConfiguration('trackerId', $tracking['tracker']['trackerId']);
        $eqLogic->setConfiguration('archived', 0);
        $eqLogic->save(true);
        $eqLogic->updateCmds(parcelTracking_Ship24API::formatParcel($tracking, config::byKey('timezone')));

        log::add('parcelTracking', 'debug', '└─End of Ship24 parcel registration : ['.$result->httpCode.']');
        self::refreshShip24Quota();
        return [ 'Code' => 0, 'Source' => 'ship24' ];
    }

    /* Arrêt du suivi Ship24 (colis archivé ou supprimé) */
    private static function unsubscribeShip24Parcel($eqLogic) {

        $trackerId = $eqLogic->getConfiguration('trackerId');
        $myShip24 = self::getShip24API();
        if ( $trackerId == '' || $myShip24 === null ) { return false; }
        try {
            $result = $myShip24->unsubscribeParcel($trackerId);
            return ( $result->httpCode == 200 );
        } catch (Exception $e) {
            log::add('parcelTracking', 'debug', '| Unable to stop the Ship24 tracking : '.$e->getMessage());
            return false;
        }
    }

    /* Colis repassé sur 17Track : arrêt du suivi Ship24 */
    private static function releaseShip24Parcel($eqLogic) {

        log::add('parcelTracking', 'debug', '| Parcel previously tracked via Ship24 : Ship24 tracking stopped');
        self::unsubscribeShip24Parcel($eqLogic);
        $eqLogic->setConfiguration('source', '');
        $eqLogic->setConfiguration('trackerId', '');
        $eqLogic->save(true);
    }

    /*     * *********************Méthodes d'instance************************* */

    // Fonction exécutée automatiquement avant la création de l'équipement
    public function preInsert() {
    
        $defaultObject = config::byKey('defaultObject', 'parcelTracking');
        $this->setObject_id($defaultObject);
        $this->setCategory('default',1);
        $this->setIsEnable(1);
        if ( config::byKey('defaultWidget', 'parcelTracking') == "one" || config::byKey('defaultWidget', 'parcelTracking') == "none") { $this->setIsVisible(0); }
        else { $this->setIsVisible(1); }
        if ( $this->getLogicalId() != 'parcelTracking_widget' ) { $this->setConfiguration('eqLogicType', 'parcel'); }
    }

    // Fonction exécutée automatiquement après la création de l'équipement
    public function postInsert() {
    }

    // Fonction exécutée automatiquement avant la mise à jour de l'équipement
    public function preUpdate() {
    }

    // Fonction exécutée automatiquement après la mise à jour de l'équipement
    public function postUpdate() {
    }

    // Fonction exécutée automatiquement avant la sauvegarde (création ou mise à jour) de l'équipement
    public function preSave() {
    
        if ( $this->getLogicalId() != 'parcelTracking_widget' ) { $this->setLogicalId($this->getConfiguration('trackingId')); }
    }

    // Fonction exécutée automatiquement après la sauvegarde (création ou mise à jour) de l'équipement
    public function postSave() {

        if ( $this->getConfiguration('eqLogicType') != 'global') {
            $this->createCmd('status', __('Statut colis', __FILE__), 1, 'info', 'string');
            $this->createCmd('carrier', __('Transporteur', __FILE__), 2, 'info', 'string');
            $this->createCmd('origin', __('Origine', __FILE__), 3, 'info', 'string');
            $this->createCmd('destination', __('Destination', __FILE__), 4, 'info', 'string');
            $this->createCmd('states', __('Etats', __FILE__), 5, 'info', 'string');
            $this->createCmd('lastEvent', __('Dernier évènement', __FILE__), 6, 'info', 'string');
            $this->createCmd('lastState', __('Dernier état', __FILE__), 7, 'info', 'string');
            $this->createCmd('deliveryDate', __('Date de livraison', __FILE__), 8, 'info', 'string');
            $this->createCmd('source', __('Source de suivi', __FILE__), 10, 'info', 'string');

            $this->createCmd('refresh', __('Rafraichir', __FILE__), 9, 'action', 'other');
        }
        else { $this->createCmd('refreshAll', __('Rafraichir', __FILE__), 1, 'action', 'other'); }
    }

    // Fonction exécutée automatiquement avant la suppression de l'équipement
    public function preRemove() {
    
        if ( $this->getConfiguration('eqLogicType') == 'global' ) { return; }

        log::add('parcelTracking', 'debug', '┌─Command execution : removeParcel ('.$this->getName().')');
        if ( $this->getConfiguration('archived') == 1 ) {
            log::add('parcelTracking', 'debug', '└─End of parcel removal : already archived on 17Track');
            return;
        }

        if ( $this->getConfiguration('source') == 'ship24' ) {
            self::unsubscribeShip24Parcel($this);
            log::add('parcelTracking', 'debug', '└─End of parcel removal : Ship24 tracking stopped');
            return;
        }

        try {
            $trackInfoId = self::getTrackInfoId($this, false);
            if ( $trackInfoId != '' ) {
                $myAccount = self::getUserAPI();
                $result = $myAccount->archiveTrackingId($trackInfoId);
                self::saveSession($myAccount);

                $response = json_decode($result->body, true);
                if ( isset($response['Code']) && $response['Code'] == 0 ) {
                    log::add('parcelTracking', 'debug', '└─End of parcel removal : archived on 17Track');
                }
                else {
                    log::add('parcelTracking', 'warning', '| Archive refused by 17Track (code '.($response['Code'] ?? 'none').') : parcel still active in the 17Track account');
                    log::add('parcelTracking', 'debug', '└─End of parcel removal');
                }
            }
            else { log::add('parcelTracking', 'debug', '└─End of parcel removal : not found in the 17Track account, nothing to archive'); }
        } catch (Exception $e) {
            log::add('parcelTracking', 'warning', '| Unable to archive the parcel on 17Track : '.$e->getMessage());
            log::add('parcelTracking', 'debug', '└─End of parcel removal');
        }
    }

    // Fonction exécutée automatiquement après la suppression de l'équipement
    public function postRemove() {
    }

 
    /* Permet de modifier l'affichage du widget (également utilisable par les commandes)*/
    public function toHtml($_version = 'dashboard') {

        $this->emptyCacheWidget(); 		//vide le cache. Pratique pour le développement

        $replace = $this->preToHtml($_version);
		if (!is_array($replace)) {
			return $replace;
		}
		$version = jeedom::versionAlias($_version);
		$replace['#version#'] = $_version;
		$replace['#trackingId'.$this->getId().'#'] = $this->getConfiguration('trackingId');
		$replace['#ship24Enabled#'] = ( config::byKey('ship24ApiKey', 'parcelTracking') != '' ) ? 1 : 0;

		// Version des feuilles de style (date de la plus récente) : ajoutée à leur URL pour que les navigateurs ne gardent pas une ancienne version en cache
		$cssFiles = glob(__DIR__ . '/../template/dashboard/*.css');
		$replace['#css_version#'] = $cssFiles ? max(array_map('filemtime', $cssFiles)) : 0;
        
		// Traitement des commandes infos
		foreach ($this->getCmd('info') as $cmd) {
			$replace['#' . $cmd->getLogicalId() . '_id#'] = $cmd->getId();
			$replace['#' . $cmd->getLogicalId() . '_name#'] = $cmd->getName();
			$replace['#' . $cmd->getLogicalId() . '#'] = $cmd->execCmd();
			$replace['#' . $cmd->getLogicalId() . '_visible#'] = $cmd->getIsVisible();
		}

		// Traitement des commandes actions
		foreach ($this->getCmd('action') as $cmd) {
			$replace['#' . $cmd->getLogicalId() . '_id#'] = $cmd->getId();
			$replace['#' . $cmd->getLogicalId() . '_visible#'] = $cmd->getIsVisible();
		}
			
		// On definit le template à appliquer par rapport aux paramètre du plugin
		if ( config::byKey('defaultWidget', 'parcelTracking') == "one" ) { 
            $replace['#listParcels#'] = $this->buidListWidget();
            $template = 'parcelTracking_global_dashboard_v4';
        }
		else if ( config::byKey('defaultWidget', 'parcelTracking') == "all" || config::byKey('defaultWidget', 'parcelTracking') == "" ) {
            $template = 'parcelTracking_dashboard_v4'; 
        }
        else if ( config::byKey('defaultWidget', 'parcelTracking') == "plus" ) {
            if ( $this->getConfiguration('eqLogicType') == 'global') {
                $replace['#listParcels#'] = $this->buidListWidget();
                $template = 'parcelTracking_global_dashboard_v4';
            }
            if ( $this->getConfiguration('eqLogicType') == 'parcel') {
                $template = 'parcelTracking_dashboard_v4';
            }
        }
        else if ( config::byKey('defaultWidget', 'parcelTracking') == "none" ) {
            $template = 'parcelTracking_hidden_dashboard_v4'; 
        }
                
        $replace['#template#'] = $template;

        $filepath = 'plugins/'.__CLASS__.'/core/template/'.$version.'/'.$template.'.html';
        $html = template_replace($replace, getTemplate('core', $version, $template, 'parcelTracking'));
        $html = translate::exec($html, $filepath);
        return $this->postToHtml($_version, $html);
     }
    
    private function createCmd($commandName, $commandDescription, $order, $type, $subType, $isHistorized = 0, $template = [])
    {	
        $cmd = $this->getCmd(null, $commandName);
        if (!is_object($cmd)) {
            $cmd = new parcelTrackingCmd();
            $cmd->setOrder($order);
            $cmd->setName($commandDescription);
            $cmd->setEqLogic_id($this->getId());
            $cmd->setLogicalId($commandName);
            $cmd->setType($type);
            $cmd->setSubType($subType);
            $cmd->setIsHistorized($isHistorized);
            if (!empty($template)) { $cmd->setTemplate($template[0], $template[1]); }
            $cmd->save();
            log::add('parcelTracking', 'debug', '| Add command '.$cmd->getName().' (LogicalId : '.$cmd->getLogicalId().')');
        }
    }


    /*     * **********************Getteur Setteur*************************** */

    public static function testConnection($email, $password)
    {
        log::add('parcelTracking', 'debug', '┌─Command execution : testConnection');
        $myAccount = new parcelTracking_UserAPI($email, $password);
        if ( !$myAccount->login() ) {
            log::add('parcelTracking', 'debug', '└─End of testConnection : authentication failed');
            return [ 'success' => false ];
        }
        config::save('session', $myAccount->getCookies(), 'parcelTracking');

        // unum = colis actifs, cnum = plafond du compte
        $result = $myAccount->getSummary();
        $response = json_decode($result->body, true);
        log::add('parcelTracking', 'debug', '└─End of testConnection : ['.$result->httpCode.']');
        return [
            'success' => true,
            'used' => isset($response['Json']['utn']['unum']) ? (int)$response['Json']['utn']['unum'] : 0,
            'capacity' => isset($response['Json']['utn']['cnum']) ? (int)$response['Json']['utn']['cnum'] : 40
        ];
    }

    public static function registerParcel($trackingId)
    {
        log::add('parcelTracking', 'debug', '┌─Command execution : registerParcel');

        $eqLogic = self::getparcelTrackingEqLogic(trim($trackingId));
        $trackingId = strtoupper(trim($trackingId));
        log::add('parcelTracking', 'debug', '| Parcel trackingId : '.$trackingId);

        // Transporteur à paramètre additionnel avec code postal et clé API Ship24 : suivi via Ship24
        $fallback = '';
        if ( is_object($eqLogic) && self::useShip24($eqLogic) ) {
            log::add('parcelTracking', 'debug', '└─Parcel with additional parameter : tracked via Ship24');
            $register = self::registerShip24Parcel($eqLogic);
            if ( $register['Code'] !== 'quota_limit_reached' || $eqLogic->getConfiguration('source') == 'ship24' ) { return $register; }

            // Quota Ship24 atteint : suivi via 17Track, sans code postal
            $fallback = 'quota_limit_reached';
            log::add('parcelTracking', 'warning', 'Ship24 quota reached : parcel '.$trackingId.' tracked via 17Track without postal code');
            log::add('parcelTracking', 'debug', '┌─Command execution : registerParcel (17Track fallback)');
        }
        if ( is_object($eqLogic) && $eqLogic->getConfiguration('source') == 'ship24' ) { self::releaseShip24Parcel($eqLogic); }

        $myAccount = self::getUserAPI();
        $register = $myAccount->addTrackingId($trackingId);
        self::saveSession($myAccount);

        if ( is_object($eqLogic) ) {
            $parcelData = self::findParcel($trackingId, true);
            if ( $parcelData !== null && !empty($parcelData['FTrackInfoId']) ) {
                $trackInfoId = $parcelData['FTrackInfoId'];
                $eqLogic->setConfiguration('trackInfoId', $trackInfoId);
                $eqLogic->save(true);

                // Nom du colis repris dans le compte 17Track
                $myAccount = self::getUserAPI();
                $myAccount->setRemark($trackInfoId, $eqLogic->getName());

                // Transporteur imposé par l'utilisateur (sinon détection automatique par 17Track)
                $carrier = $eqLogic->getConfiguration('carrier');
                if ( $carrier != '' ) {
                    $myAccount->setCarrier($trackInfoId, $carrier, 0);
                }
                self::saveSession($myAccount);

                $eqLogic->updateCmds(parcelTracking_UserAPI::formatParcel($parcelData, config::byKey('timezone')));
            }
            else { log::add('parcelTracking', 'debug', '| Parcel not yet visible in the account : trackInfoId will be stored on next refresh'); }
        }

        log::add('parcelTracking', 'debug', '└─End of parcel registration : ['.$register->httpCode.']');

        // Colis présent dans le compte : enregistrement réussi, même si AddTrackNo l'a refusé car déjà présent
        if ( isset($parcelData['FTrackInfoId']) ) { return [ 'Code' => 0, 'Source' => '17track', 'Fallback' => $fallback ]; }
        return json_decode($register->body);
    }    

    public static function updateParcelCarrier($trackingId)
    {
        log::add('parcelTracking', 'debug', '┌─Command execution : updateParcelCarrier');

        $eqLogic = self::getparcelTrackingEqLogic(trim($trackingId));
        if ( !is_object($eqLogic) ) {
            log::add('parcelTracking', 'debug', '└─End of update parcel carrier : unknown parcel');
            return null;
        }
        if ( self::useShip24($eqLogic) || $eqLogic->getConfiguration('source') == 'ship24' ) {
            log::add('parcelTracking', 'debug', '└─Parcel with additional parameter or tracked via Ship24 : new registration');
            return self::registerParcel($trackingId);
        }
        $trackInfoId = self::getTrackInfoId($eqLogic);
        if ( $trackInfoId == '' ) {
            log::add('parcelTracking', 'debug', '└─End of update parcel carrier : parcel not found in the 17Track account');
            return null;
        }

        $carrier = (int)$eqLogic->getConfiguration('carrier');
        $parcelData = self::findParcel($trackingId);
        $secondCarrier = ( $carrier != 0 && isset($parcelData['FSecondCarrier']) ) ? (int)$parcelData['FSecondCarrier'] : 0;          // 2e transporteur (dernier kilomètre) conservé

        $myAccount = self::getUserAPI();
        $result = $myAccount->setCarrier($trackInfoId, $carrier, $secondCarrier);
        self::saveSession($myAccount);
        log::add('parcelTracking', 'debug', '└─End of update parcel carrier : ['.$result->httpCode.']');
        return json_decode($result->body);
    }

    /* Archive le colis sur 17Track */
    public function archiveParcel() {

        log::add('parcelTracking', 'debug', '┌─Command execution : archiveParcel ('.$this->getName().')');
        if ( $this->getConfiguration('source') == 'ship24' ) {
            self::unsubscribeShip24Parcel($this);
            $this->setConfiguration('archived', 1);
            $this->save(true);
            log::add('parcelTracking', 'debug', '└─End of parcel archive : Ship24 tracking stopped, last known state kept');
            return true;
        }

        try {
            $trackInfoId = self::getTrackInfoId($this);
            if ( $trackInfoId == '' ) {
                log::add('parcelTracking', 'debug', '└─End of parcel archive : not found in the 17Track account, nothing to archive');
                return false;
            }

            $myAccount = self::getUserAPI();
            $result = $myAccount->archiveTrackingId($trackInfoId);
            self::saveSession($myAccount);

            $response = json_decode($result->body, true);
            if ( !isset($response['Code']) || $response['Code'] != 0 ) {
                log::add('parcelTracking', 'debug', '└─End of parcel archive : refused by 17Track, will be retried tomorrow');
                return false;
            }

            $this->setConfiguration('archived', 1);
            $this->save(true);
            log::add('parcelTracking', 'debug', '└─End of parcel archive : archived, last known state kept in Jeedom');
            return true;
        } catch (Exception $e) {
            log::add('parcelTracking', 'warning', '| Unable to archive the parcel on 17Track : '.$e->getMessage());
            log::add('parcelTracking', 'debug', '└─End of parcel archive');
            return false;
        }
    }

    public function refreshParcelInfo()
    {
        $trackingId = strtoupper(trim($this->getConfiguration('trackingId')));
        log::add('parcelTracking', 'debug', '┌─Command execution : refresh ('.$this->getName().')');
        log::add('parcelTracking', 'debug', '| Parcel trackingId : '.$trackingId);

        if ( $trackingId == '' ) {
            log::add('parcelTracking', 'debug', '└─No tracking number : nothing to refresh');
            return false;
        }

        if ( $this->getConfiguration('archived') == 1 ) {
            log::add('parcelTracking', 'debug', '└─Parcel archived on 17Track : last known state kept');
            return false;
        }

        if ( $this->getConfiguration('source') == 'ship24' ) { return $this->refreshShip24Parcel(); }

        $parcelData = self::findParcel($trackingId);

        if ( $parcelData === null ) {
            // Colis absent du compte (jamais enregistré, archivé ou purgé par 17Track)
            log::add('parcelTracking', 'debug', '└─Parcel not found in the 17Track account : last known state kept');
            return false;
        }

        if ( !empty($parcelData['FTrackInfoId']) && $this->getConfiguration('trackInfoId') != $parcelData['FTrackInfoId'] ) {
            $this->setConfiguration('trackInfoId', $parcelData['FTrackInfoId']);
            $this->save(true);
        }

        $this->updateCmds(parcelTracking_UserAPI::formatParcel($parcelData, config::byKey('timezone')));
        log::add('parcelTracking', 'debug', '└─End of parcel info refresh');
        return true;
    }

    /* Mise à jour des commandes à partir d'un colis au format commun des API (voir formatParcel() dans 3rdparty) */
    public function updateCmds($parcel) {

        $notification = false;
        $unavailable = __('Indisponible', __FILE__);

        //source : service de suivi (logo et lien vers son tableau de bord sur le widget)
        $this->checkAndUpdateCmd('source', $parcel['source']);

        //status
        $this->checkAndUpdateCmd('status', ( $parcel['status'] != '' ) ? $parcel['status'] : $unavailable);

        //carrier : transporteur fourni par la source (le 2e transporteur pour 17Track), sinon celui choisi dans l'équipement
        $carrierKey = !empty($parcel['carrier']) ? $parcel['carrier'] : $this->getConfiguration('carrier');
        $this->checkAndUpdateCmd('carrier', self::getCarrierName($carrierKey));

        //origin - destination
        $this->checkAndUpdateCmd('origin', ( $parcel['origin'] != '' ) ? $parcel['origin'] : $unavailable);
        $this->checkAndUpdateCmd('destination', ( $parcel['destination'] != '' ) ? $parcel['destination'] : $unavailable);

        //lastState
        $lastEvent = null;
        if ( count($parcel['events']) > 0 ) {
            $this->checkAndUpdateCmd('lastState', str_replace("'", " ", $parcel['events'][0]['description']));
            if ( $parcel['events'][0]['datetime'] != '' ) { $lastEvent = $parcel['events'][0]['datetime']; }
        }
        else { $this->checkAndUpdateCmd('lastState', $unavailable); }

        //states : historique complet fourni par la source
        if ( $parcel['fullHistory'] ) {
            $states = [];
            foreach ($parcel['events'] as $event) {
                if ( $event['datetime'] != '' ) { $states[] = $this->formatState($event); }
            }
            if ( count($states) > 0 ) { $this->checkAndUpdateCmd('states', json_encode([ 'states' => $states ])); }
        }

        //lastEvent - deliveryDate
        if ( $lastEvent !== null ) {
            if ( $this->checklastEvent($lastEvent) == true ) {
                $notification = true;
                // Source ne fournissant que le dernier évènement : l'historique est reconstitué au fil des rafraîchissements
                if ( !$parcel['fullHistory'] ) {
                    $state = $this->formatState($parcel['events'][0]);
                    $this->addState($state['date'], $state['time'], $state['location'], $state['status']);
                }
            }
            $this->checkAndUpdateCmd('lastEvent', $lastEvent);

            if ( $parcel['status'] == 'Delivered' ) { $this->checkAndUpdateCmd('deliveryDate', $lastEvent); }
            else { $this->checkAndUpdateCmd('deliveryDate', $unavailable); }
        }
        else {
            $this->checkAndUpdateCmd('lastEvent', $unavailable);
            $this->checkAndUpdateCmd('deliveryDate', $unavailable);
        }

        if ( $notification == true ) { $this->sendNotification(); }
    }

    /* Évènement au format commun -> élément de la commande states */
    private function formatState($event) {

        $datetime = new DateTime($event['datetime']);
        return [
            "date" => $datetime->format('d/m/Y'),
            "time" => $event['hasTime'] ? $datetime->format('H\hi') : '',
            "location" => str_replace("'", " ", $event['location']),
            "status" => str_replace("'", " ", $event['description'])
        ];
    }

    /* Rafraîchissement d'un colis suivi via Ship24 (lecture des résultats gratuite, sans consommer le quota) */
    public function refreshShip24Parcel()
    {
        $myShip24 = self::getShip24API();
        if ( $myShip24 === null ) {
            log::add('parcelTracking', 'debug', '└─Ship24 API key missing : last known state kept');
            return false;
        }

        $trackerId = $this->getConfiguration('trackerId');
        if ( $trackerId != '' ) { $result = $myShip24->getParcelResults($trackerId); }
        else { $result = $myShip24->searchParcelResults(strtoupper(trim($this->getConfiguration('trackingId')))); }

        $response = json_decode($result->body, true);
        if ( !isset($response['data']['trackings'][0]) ) {
            log::add('parcelTracking', 'debug', '└─Parcel not found in Ship24 : last known state kept');
            return false;
        }

        $tracking = $response['data']['trackings'][0];
        if ( $trackerId == '' && !empty($tracking['tracker']['trackerId']) ) {
            $this->setConfiguration('trackerId', $tracking['tracker']['trackerId']);
            $this->save(true);
        }

        $this->updateCmds(parcelTracking_Ship24API::formatParcel($tracking, config::byKey('timezone')));
        log::add('parcelTracking', 'debug', '└─End of parcel info refresh (Ship24)');
        return true;
    }

    /* Ajoute un évènement en tête de l'historique (commande states) */
    public function addState($date, $time, $location, $status) {

        $states = json_decode($this->getCmd('info', 'states')->execCmd(), true);
        if ( !is_array($states) || !isset($states['states']) || !is_array($states['states']) ) { $states = [ 'states' => [] ]; }

        array_unshift($states['states'], [ "date" => $date, "time" => $time, "location" => $location, "status" => $status ]);
        $this->checkAndUpdateCmd('states', json_encode($states));
    }
    
    public function checklastEvent($lastEvent) {
        
        $cmd = $this->getCmd('info', 'lastEvent');
        $previousEvent = $cmd->execCmd();
        if ( $lastEvent != $previousEvent ) {
            if ( $previousEvent != null ) { log::add('parcelTracking', 'debug', '| Result checklastEvent : new event - '.$lastEvent.' != '.$previousEvent); }
            else { log::add('parcelTracking', 'debug', '| Result checklastEvent : new event - '.$lastEvent.' != null'); }
            return true;
        }
        else {
            log::add('parcelTracking', 'debug', '| Result checklastEvent : no change - '.$lastEvent.' == '.$previousEvent );
            return false;
        }
    }
    
    public function sendNotification() {

        // Information
        $info = json_decode($this->getCmd('info','states')->execCmd(),true);
        $name = $this->getName();
        $object = $this->getObject_id();
        $trackingId = $this->getConfiguration('trackingId');
        $carrier = $this->getCmd('info','carrier')->execCmd();
        $status = $this->getCmd('info','status')->execCmd();
        $lastState = $info['states'][0]['status'];
        $lastDate = $info['states'][0]['date'];
        $lastTime = $info['states'][0]['time'];
        $lastLocation = $info['states'][0]['location'];
        $url = network::getNetworkAccess('external').'/index.php?v=d&p=dashboard&object_id='.$object;
		        
        // Cmd
        $cmdNotifications = config::byKey('cmdNotifications', 'parcelTracking');
        $formatNotifications = config::byKey('formatNotifications', 'parcelTracking');
        if ( $cmdNotifications != null) {
            if ( $formatNotifications != null ) {
                $title = 'Suivi colis '.$name;
                $message = $this->buildNotifications($name, $trackingId, $carrier, $status, $lastState, $lastDate, $lastTime, $lastLocation, $url);
            }
            else {
                $title = 'Suivi colis '.$name.' - '.$trackingId;
                $message = $lastState;
            }
            $data = [
                'title' => $title,
                'message' => $message,
            ];
            
            if (strpos($cmdNotifications, '&&') !== false) {
                $cmds = explode(' && ', $cmdNotifications);
                $cmds = array_map('trim', $cmds);                           // On supprime les espaces autour de chaque valeur
                foreach ($cmds as $cmd) {
                    cmd::byString($cmd)->execCmd($data);
                    log::add('parcelTracking', 'debug', '| Send notification - cmdId : '.$cmd.' - title : '.$title. ' - message : '.$message );
                }
            }
            else {
                cmd::byString($cmdNotifications)->execCmd($data);
                log::add('parcelTracking', 'debug', '| Send notification - cmdId : '.$cmdNotifications.' - title : '.$title. ' - message : '.$message );
            }
        }

        // Scenario
        $scenarioNotifications = config::byKey('scenarioNotifications', 'parcelTracking');
        if ( $scenarioNotifications != null) {
            $tags = $this->buildTags($name, $object, $trackingId, $carrier, $status, $lastState, $lastDate, $lastTime, $lastLocation, $url);
            $scenario = scenario::byString($scenarioNotifications);
            $scenario->setTags($tags);
            $scenario->execute();
            log::add('parcelTracking', 'debug', '| Send notification - scenarioId : #'.$scenario->getId().'# - tags : '.json_encode($tags) );
        }
    }

    /* Rafraîchit le widget global : sa liste de colis est construite à l'affichage (buidListWidget) */
    public static function refreshGlobalWidget() {

        $globalWidget = eqLogic::byLogicalId('parcelTracking_widget', 'parcelTracking');
        if ( is_object($globalWidget) && $globalWidget->getIsEnable() == 1 ) {
            $globalWidget->refreshWidget();
        }
    }

    public static function isRefreshAllInProgress() {

        return self::$_refreshAllInProgress;
    }

    public static function refreshAll() {

        log::add('parcelTracking', 'debug', '┌─Command execution : refreshAll');

        $parcels = [];
        $has17TrackParcels = false;
        foreach (eqLogic::byType('parcelTracking', true) as $parcelTracking) {
            // Hors widget global, colis archivés et colis sans numéro de suivi
            if ( $parcelTracking->getConfiguration('eqLogicType') != 'global' && $parcelTracking->getConfiguration('archived') != 1 && trim($parcelTracking->getConfiguration('trackingId')) != '' ) {
                $parcels[] = $parcelTracking;
                if ( $parcelTracking->getConfiguration('source') != 'ship24' ) { $has17TrackParcels = true; }
            }
        }
        if ( count($parcels) == 0 ) {
            log::add('parcelTracking', 'debug', '| No parcel to refresh');
            log::add('parcelTracking', 'debug', '└─End of refreshAll');
            return;
        }

        // Un seul appel GetTrackInfoList pour tous les colis 17Track, réutilisé par chaque commande refresh
        $list17Track = true;
        if ( $has17TrackParcels ) {
            try {
                self::getParcelsList(true);
            } catch (Exception $e) {
                log::add('parcelTracking', 'warning', '| Unable to retrieve the 17Track parcels list : '.$e->getMessage());
                $list17Track = false;
            }
        }

        self::$_refreshAllInProgress = true;
        foreach ($parcels as $parcelTracking) {
            // Liste 17Track indisponible : seuls les colis suivis via Ship24 sont rafraîchis
            if ( !$list17Track && $parcelTracking->getConfiguration('source') != 'ship24' ) { continue; }
            $cmdRefresh = $parcelTracking->getCmd(null, 'refresh');
            if (!is_object($cmdRefresh) ) {
                continue;
            }
            $cmdRefresh->execCmd();
        }
        self::$_refreshAllInProgress = false;

        self::refreshGlobalWidget();
        log::add('parcelTracking', 'debug', '| Global widget refreshed');
        log::add('parcelTracking', 'debug', '└─End of refreshAll');
    }

    public static function removeParcel($eqLogicId)
    {
        $eqLogic = eqLogic::byId($eqLogicId);
        if( is_object($eqLogic) ) {
            $eqLogic->remove();
        }

        foreach (eqLogic::byType('parcelTracking', true) as $parcelTracking) {		   
            $parcelTracking->refreshWidget();
        }	
    }

    /* Supprime tous les colis livrés (bouton du widget global) */
    public static function removeDeliveredParcels()
    {
        log::add('parcelTracking', 'debug', '┌─Command execution : removeDeliveredParcels');
        $nbRemoved = 0;
        foreach (eqLogic::byType('parcelTracking', true) as $parcelTracking) {
            if ( $parcelTracking->getConfiguration('eqLogicType') == 'global' || $parcelTracking->getParcelCmdValue('status') != 'Delivered' ) { continue; }
            log::add('parcelTracking', 'debug', '| Remove delivered parcel '.$parcelTracking->getName().' (trackingId : '.$parcelTracking->getConfiguration('trackingId').')');
            $parcelTracking->remove();                                          // preRemove() archive le colis sur 17Track s'il ne l'est pas déjà
            $nbRemoved++;
        }

        foreach (eqLogic::byType('parcelTracking', true) as $parcelTracking) {
            $parcelTracking->refreshWidget();
        }
        log::add('parcelTracking', 'debug', '| '.$nbRemoved.' delivered parcel(s) removed');
        log::add('parcelTracking', 'debug', '└─End of removeDeliveredParcels');
        return $nbRemoved;
    }

    public static function addParcel($name, $trackingId, $carrier, $postalCode = '')
    {
        log::add('parcelTracking', 'debug', '┌─Command execution : addParcel');
        $parcel = new parcelTracking();
        $parcel->setEqType_name('parcelTracking');
        $parcel->setName($name);
        $parcel->setConfiguration('trackingId', $trackingId);
        $parcel->setConfiguration('carrier', $carrier);
        $parcel->setConfiguration('postalCode', trim($postalCode));
        if ( $carrier == "" ) { $log_carrier = "none"; }
        else { $log_carrier = $carrier; }
        log::add('parcelTracking', 'debug', '| Add parcel (name : '.$name.' - trackingId : '.$trackingId.' - carrier : '.$log_carrier.' - postal code : '.( trim($postalCode) != '' ? 'set' : 'none' ).')');
        $parcel->save();

        parcelTracking::registerParcel($trackingId);
        
        foreach (eqLogic::byType('parcelTracking', true) as $parcelTracking) {		   
            $parcelTracking->refreshWidget();
        }
        log::add('parcelTracking', 'debug', '└─End of addParcel');
    }

    public static function refreshCarriersList() {

        log::add('parcelTracking', 'debug', '┌─Command execution : refreshCarriersList');
    
        // Update apicarrier.all.json
        $result1 = self::updateJsonFile(
            'https://res.17track.net/asset/carrier/info/apicarrier.all.json',
            __DIR__ . '/../../data/apicarrier.all.json',
            ['key', '_name', '_country_iso'],
            'apicarrier.all.json'
        );
        
        if (!$result1['success']) {
            log::add('parcelTracking', 'debug', '└─End of refreshCarriersList');
            return $result1;
        }
        
        // Update additional_parameters.json
        $result2 = self::updateJsonFile(
            'https://res.17track.net/asset/carrier/info/additional_parameters.json',
            __DIR__ . '/../../data/additional_parameters.json',
            ['key', 'parameters'],
            'additional_parameters.json',
            true
        );
        
        if (!$result2['success']) {
            log::add('parcelTracking', 'debug', '└─End of refreshCarriersList');
            return $result2;
        }
        
        log::add('parcelTracking', 'debug', '└─End of refreshCarriersList');

        // Liste Ship24 et correspondances, calculées à partir des listes 17Track (uniquement avec une clé API Ship24)
        if ( config::byKey('ship24ApiKey', 'parcelTracking') != '' ) { $result1['ship24'] = self::refreshShip24Couriers(); }
        return $result1;
    }

    /* Met à jour le compteur "colis actifs / plafond" du compte 17Track (paramètre quota) */
    public static function refreshQuota()
    {
        log::add('parcelTracking', 'debug', '┌─Command execution : refreshQuota');
        try {
            $myAccount = self::getUserAPI();
            $result = $myAccount->getSummary();
            self::saveSession($myAccount);

            $response = json_decode($result->body, true);
            if ( isset($response['Json']['utn']['unum']) && isset($response['Json']['utn']['cnum']) ) {
                $quota = (int)$response['Json']['utn']['unum'].' / '.(int)$response['Json']['utn']['cnum'];
                config::save('quota', $quota, 'parcelTracking');
                log::add('parcelTracking', 'debug', '| Quota : '.$quota);
                log::add('parcelTracking', 'debug', '└─End of refreshQuota');
            }
            else { log::add('parcelTracking', 'debug', '└─End of refreshQuota : counter unavailable'); }
        } catch (Exception $e) {
            log::add('parcelTracking', 'debug', '└─Unable to refresh the 17Track counter : '.$e->getMessage());
        }
    }

    private static function updateJsonFile($url, $target, $requiredKeys, $fileName, $validateParameters = false) {
        
        // Nombre d'entrées du fichier actuel (0 s'il n'existe pas encore)
        $previous = 0;
        if ( is_readable($target) ) {
            $previousData = json_decode(file_get_contents($target), true);
            if ( is_array($previousData) ) { $previous = count($previousData); }
        }
        
        $jsonContent = file_get_contents($url);
        if ($jsonContent === false) {
            log::add('parcelTracking', 'debug', '| Result updateJsonFile() - Unable to fetch file "'.$fileName.'" from URL');
            return ['success' => false];
        }
        
        $data = json_decode($jsonContent, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            log::add('parcelTracking', 'debug', '| Result updateJsonFile() - Retrieved content "'.$fileName.'" is not valid JSON : '.json_last_error_msg());
            return ['success' => false];
        }
        
        if (!is_array($data)) {
            log::add('parcelTracking', 'debug', '| Result updateJsonFile() - JSON "'.$fileName.'" does not contain an array');
            return ['success' => false];
        }
        
        foreach ($data as $index => $item) {
            if (!is_array($item)) {
                log::add('parcelTracking', 'debug', '| Result updateJsonFile() - Element at index '.$index.' in "'.$fileName.'" is not an array');
                return ['success' => false];
            }
            
            // apicarrier.all.json
            foreach ($requiredKeys as $key) {
                if (!isset($item[$key])) {
                    log::add('parcelTracking', 'debug', '| Result updateJsonFile() - Element at index '.$index.' in "'.$fileName.'" does not contain required key: '.$key);
                    return ['success' => false];
                }
            }
            
            // additional_parameters.json
            if ($validateParameters) {
                if (!is_array($item['parameters']) || empty($item['parameters'])) {
                    log::add('parcelTracking', 'debug', '| Result updateJsonFile() - Element at index '.$index.' in "'.$fileName.'" has invalid parameters array');
                    return ['success' => false];
                }
                
                if (!isset($item['parameters'][0]['description']) || !isset($item['parameters'][0]['sample'])) {
                    log::add('parcelTracking', 'debug', '| Result updateJsonFile() - Element at index '.$index.' in "'.$fileName.'" parameters missing description or sample');
                    return ['success' => false];
                }
            }
        }
       
        if (file_put_contents($target, $jsonContent) === false) {
            log::add('parcelTracking', 'debug', '| Result updateJsonFile() - Unable to write file "'.$fileName.'"');
            return ['success' => false];
        }
        
        log::add('parcelTracking', 'debug', '| Result updateJsonFile() - File "'.$fileName.'" updated successfully');
        log::add('parcelTracking', 'debug', '| Result updateJsonFile() - Previous entries: '.$previous.' - Current entries: '.count($data));
        
        return [
            'success' => true,
            'count' => count($data),
            'timestamp' => date('d-m-Y H:i', filemtime($target))
        ];
    }
}


class parcelTrackingCmd extends cmd {

    /*     * *************************Attributs****************************** */

    /*     * ***********************Methode static*************************** */

    /*     * *********************Methode d'instance************************* */

    /*
    * Permet d'empêcher la suppression des commandes même si elles ne sont pas dans la nouvelle configuration de l'équipement envoyé en JS
    public function dontRemoveCmd() {
        return true;
    }
    */

    // Exécution d'une commande
    public function execute($_options = array()) {
    
        $eqLogic = $this->getEqLogic(); 										// On récupère l'éqlogic de la commande $this
        $logicalId = $this->getLogicalId();

        try {
            switch ($logicalId) {
                case 'refresh':
                    $eqLogic->refreshParcelInfo();
                    break;
                case 'refreshAll':
                    $eqLogic->refreshAll();
                    break;
                default:
                throw new \Exception("Unknown command", 1);
                break;
            }
        } catch (Exception $e) {
            echo 'Exception : ',  $e->getMessage(), "\n";
            log::add('parcelTracking', 'debug', '└─Command execution error : '.$logicalId.' - '.$e->getMessage());
        }

        // refreshAll rafraîchit lui-même le widget global (une seule fois, après tous les colis)
        if ( $logicalId != 'refreshAll' ) { $eqLogic->refreshWidget(); }

        // Colis rafraîchi seul (bouton du widget) : le widget global affiche aussi son état
        if ( $logicalId == 'refresh' && !parcelTracking::isRefreshAllInProgress() ) { parcelTracking::refreshGlobalWidget(); }
    }

    /*     * **********************Getteur Setteur*************************** */

}
