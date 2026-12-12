<?php

/*
* A PHP Client for Ship24 Tracking API
*
* Format commun des colis renvoyé par formatParcel() (identique pour toutes les sources de suivi) :
*  [
*    'source'      => source de suivi : 17track, ship24...
*    'status'      => NotFound, InfoReceived, InTransit, OutForDelivery, Expired, AvailableForPickup, DeliveryFailure, Delivered, Exception, Unknown ('' si non fourni)
*    'carrier'     => clé du transporteur dans la liste 17Track (0 si non fourni : transporteur choisi dans l'équipement)
*    'origin'      => code pays ISO ('' si non fourni)
*    'destination' => code pays ISO ('' si non fourni)
*    'events'      => [ [ 'datetime' => 'Y-m-d\TH:i:sP' au fuseau demandé ('' si non fourni), 'hasTime' => bool,
*                         'location' => string, 'description' => string ], ... ] du plus récent au plus ancien
*    'fullHistory' => true si events contient tout l'historique, false si seulement le dernier évènement
*  ]
*/


class parcelTracking_Ship24API {

	const API_URL = 'https://api.ship24.com/public/v1';

	/* Correspondances manuelles transporteur 17Track (key) -> courierCode Ship24, prioritaires sur la correspondance automatique */
	const CARRIERS = [
		100304 => 'mondialrelay',
		100436 => 'nacex'
	];

	/* Lettres accentuées -> lettres simples (comparaison des noms) */
	const ACCENTS = [
		'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'À' => 'a', 'Á' => 'a', 'Â' => 'a', 'Ä' => 'a',
		'ç' => 'c', 'Ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'È' => 'e', 'É' => 'e', 'Ê' => 'e', 'Ë' => 'e',
		'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'Î' => 'i', 'Ï' => 'i', 'ñ' => 'n', 'Ñ' => 'n',
		'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o', 'Ô' => 'o', 'Ö' => 'o', 'Ø' => 'o',
		'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'Û' => 'u', 'Ü' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'ß' => 'ss'
	];

	/* @var string apiKey */
	private $apiKey = null;


	public function __construct($apiKey) {

		$this->apiKey = $apiKey;
	}


	public function __destruct() {
	}


	private function _setHeader($extra_headers = [])
	{
		$headers = [
			'Content-Type: application/json',
			'Accept: application/json',
			'Authorization: Bearer '.$this->apiKey
		];

		// Headers supplémentaires
		if ( count($extra_headers) ) {
			foreach ($extra_headers as $header) { $headers[] = $header; }
		}

		return $headers;
	}


	private function _request($url, $method, $data = null, $extra_headers = [])
	{
		$ch = curl_init();
		$headers = $this->_setHeader($extra_headers);

		// Default CURL options
		curl_setopt($ch, CURLOPT_URL, $url);
		curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
		curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_ENCODING, "");
		curl_setopt($ch, CURLOPT_MAXREDIRS, 10);
		curl_setopt($ch, CURLOPT_TIMEOUT, 70);                                  // POST /trackers/track peut répondre en près d'une minute
		curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
		curl_setopt($ch, CURLOPT_VERBOSE, false);
		curl_setopt($ch, CURLOPT_HEADER, true);

		// Set data
		if ( $data !== null ) {
			$data_str = json_encode($data);
			curl_setopt($ch, CURLOPT_POSTFIELDS, $data_str);
		}
		curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

		// Execute request
		$response = curl_exec($ch);
		if (!$response) {
			$curlError = curl_error($ch);
			curl_close($ch);
			unset($ch);
			throw new \Exception('Unable to retrieve data : '.$curlError);
		}

		// Get response
		$headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
		$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$header = substr($response, 0, $headerSize);
		$body = substr($response, $headerSize);

		curl_close($ch);
		unset($ch);

		return (object)[
			'headers' => $header,
			'body' => $body,
			'httpCode' => $httpCode
		];
	}


	/* Appel de l'API et journalisation du résultat (coordonnées du destinataire masquées dans les logs) */
	private function _call($apiMethod, $path, $method, $data = null)
	{
		$url = $this::API_URL.$path;
		$result = $this->_request($url, $method, $data);

		$response = json_decode($result->body, true);
		if ( isset($response['data']['trackings']) && is_array($response['data']['trackings']) ) {
			foreach ($response['data']['trackings'] as $index => $tracking) {
				if ( isset($tracking['shipment']['recipient']) ) { $response['data']['trackings'][$index]['shipment']['recipient'] = null; }
			}
			$logBody = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		}
		else { $logBody = str_replace('\n', '', $result->body); }

		// Quota atteint (403) ou trop d'appels (429) : pas de 2e essai, le prochain rafraîchissement réessaiera
		if ( $result->httpCode == 403 || $result->httpCode == 429 ) {
			log::add('parcelTracking', 'debug', '| Request refused by Ship24 (HTTP '.$result->httpCode.') : retry on next refresh');
		}

		log::add('parcelTracking', 'debug', '| Result '.$apiMethod.'() request : ['.$result->httpCode.'] - '.$logBody);
		return $result;
	}


	/* Liste des transporteurs (gratuit, 1 appel par seconde maximum) */
	public function getCouriers() {

		return $this->_call('getCouriers', '/couriers', 'GET');
	}


	/* Quota de l'offre (5 appels par minute maximum) */
	public function getQuota() {

		return $this->_call('getQuota', '/quotas', 'GET');
	}


	/* Création du suivi et premiers résultats (consomme 1 colis du quota, sauf si le même suivi existe déjà) */
	public function trackParcel($trackingId, $courierCode = '', $postalCode = '', $countryCode = '') {

		$param = [ 'trackingNumber' => $trackingId ];
		if ( $courierCode != '' ) { $param['courierCode'] = [ $courierCode ]; }
		if ( $postalCode != '' ) { $param['destinationPostCode'] = $postalCode; }
		if ( $countryCode != '' ) { $param['destinationCountryCode'] = strtoupper($countryCode); }

		return $this->_call('trackParcel', '/trackers/track', 'POST', $param);
	}


	/* Résultats d'un suivi existant (gratuit) */
	public function getParcelResults($trackerId) {

		return $this->_call('getParcelResults', '/trackers/'.rawurlencode($trackerId).'/results', 'GET');
	}


	/* Résultats des suivis existants pour un numéro (gratuit) */
	public function searchParcelResults($trackingId) {

		return $this->_call('searchParcelResults', '/trackers/search/'.rawurlencode($trackingId).'/results', 'GET');
	}


	/* Arrêt du suivi (colis livré ou supprimé) */
	public function unsubscribeParcel($trackerId) {

		return $this->_call('unsubscribeParcel', '/trackers/'.rawurlencode($trackerId), 'PATCH', [ 'isSubscribed' => false ]);
	}


	/* Correspondance manuelle d'un transporteur 17Track ('' si aucune) */
	public static function getCourierCode($carrierKey) {

		return isset(self::CARRIERS[(int)$carrierKey]) ? self::CARRIERS[(int)$carrierKey] : '';
	}


	/* Correspondance automatique d'un transporteur 17Track avec la liste Ship24 (null si aucune)
	*  1. même site internet (pays compatible, ou site présent une seule fois dans la liste Ship24)
	*  2. nom "Marque (CC)" : même marque et même pays
	*  3. même nom, pays compatible
	*/
	public static function matchCourier($name, $url, $countryIso, $couriers) {

		$countryIso = strtoupper($countryIso);
		$domain = self::_getDomain($url);
		$normalizedName = self::_normalizeName($name);
		$countryTag = self::_getCountryTag($name);

		// 1. Site internet
		if ( $domain != '' ) {
			$sameDomain = [];
			$compatible = [];
			foreach ($couriers as $courier) {
				if ( self::_getDomain($courier['website']) != $domain ) { continue; }
				$sameDomain[] = $courier;
				if ( self::_isCompatible($courier, $countryIso, $countryTag) ) { $compatible[] = $courier; }
			}
			$courier = self::_getUnique($compatible, $countryIso);
			if ( $courier !== null ) { return [ 'code' => $courier['courierCode'], 'method' => 'domain' ]; }
			if ( count($sameDomain) == 1 ) { return [ 'code' => $sameDomain[0]['courierCode'], 'method' => 'domain' ]; }
		}

		// 2. Marque + pays
		if ( $countryTag != '' && $countryTag == $countryIso && $normalizedName != '' ) {
			$brand = explode(' ', $normalizedName)[0];
			$suffix = '-'.( $countryIso == 'GB' ? 'uk' : strtolower($countryIso) );
			$sameBrand = [];
			foreach ($couriers as $courier) {
				$courierCountry = self::_getCountry($courier);
				$suffixMatch = ( $courierCountry == '' && substr($courier['courierCode'], -strlen($suffix)) == $suffix );
				if ( $courierCountry != $countryIso && !$suffixMatch ) { continue; }
				if ( explode(' ', self::_normalizeName($courier['courierName']))[0] == $brand ) { $sameBrand[] = $courier; }
			}
			if ( count($sameBrand) == 1 ) { return [ 'code' => $sameBrand[0]['courierCode'], 'method' => 'brand' ]; }
		}

		// 3. Nom
		if ( $normalizedName != '' ) {
			$sameName = [];
			foreach ($couriers as $courier) {
				if ( self::_normalizeName($courier['courierName']) == $normalizedName && self::_isCompatible($courier, $countryIso, $countryTag) ) { $sameName[] = $courier; }
			}
			$courier = self::_getUnique($sameName, $countryIso);
			if ( $courier !== null ) { return [ 'code' => $courier['courierCode'], 'method' => 'name' ]; }
		}

		return null;
	}


	/* Domaine principal d'une adresse (my.dxdelivery.com -> dxdelivery.com, www.dpd.co.uk -> dpd.co.uk) */
	private static function _getDomain($url) {

		if ( empty($url) ) { return ''; }
		if ( strpos($url, '://') === false ) { $url = 'http://'.$url; }
		$host = parse_url($url, PHP_URL_HOST);
		if ( empty($host) ) { return ''; }
		$host = preg_replace('/^www\d?\./', '', strtolower($host));
		$parts = explode('.', $host);
		$count = count($parts);
		$keep = ( $count > 2 && in_array($parts[$count - 2], [ 'co', 'com', 'net', 'org', 'gov', 'ac' ]) ) ? 3 : 2;
		return implode('.', array_slice($parts, -$keep));
	}

	/* Nom simplifié : sans accents, sans parenthèses, minuscules et chiffres uniquement */
	private static function _normalizeName($name) {

		$name = strtolower(strtr((string)$name, self::ACCENTS));
		$name = preg_replace('/\(.*?\)/', ' ', $name);
		$name = preg_replace('/[^a-z0-9]+/', ' ', $name);
		return trim($name);
	}

	/* Pays indiqué dans le nom : "GLS (HU)" -> HU */
	private static function _getCountryTag($name) {

		return preg_match('/\(([A-Z]{2})\)/', (string)$name, $match) ? $match[1] : '';
	}

	private static function _getCountry($courier) {

		return empty($courier['countryCode']) ? '' : strtoupper($courier['countryCode']);
	}

	/* Transporteur Ship24 international ou du même pays, sans pays contradictoire dans le nom */
	private static function _isCompatible($courier, $countryIso, $countryTag) {

		$courierCountry = self::_getCountry($courier);
		if ( $courierCountry != '' && $courierCountry != $countryIso ) { return false; }
		$courierTag = self::_getCountryTag($courier['courierName']);
		return !( $courierTag != '' && $countryTag != '' && $courierTag != $countryTag );
	}

	/* Candidat unique, en privilégiant le même pays (null si aucun ou ambigu) */
	private static function _getUnique($couriers, $countryIso) {

		if ( count($couriers) > 1 ) {
			$sameCountry = [];
			foreach ($couriers as $courier) {
				if ( self::_getCountry($courier) == $countryIso ) { $sameCountry[] = $courier; }
			}
			$couriers = $sameCountry;
		}
		return ( count($couriers) == 1 ) ? $couriers[0] : null;
	}


	/* Résultat de suivi (data.trackings[0]) au format commun : historique complet */
	public static function formatParcel($tracking, $timezone) {

		$shipment = ( isset($tracking['shipment']) && is_array($tracking['shipment']) ) ? $tracking['shipment'] : [];

		// Évènements datés, triés du plus récent au plus ancien
		$timestamps = [];
		$events = [];
		$trackingEvents = ( isset($tracking['events']) && is_array($tracking['events']) ) ? $tracking['events'] : [];
		foreach ($trackingEvents as $event) {
			if ( empty($event['occurrenceDatetime']) ) { continue; }
			$datetime = self::_getEventDate($event, $timezone);
			$timestamps[] = $datetime->getTimestamp();
			$events[] = [
				'datetime' => $datetime->format('Y-m-d\TH:i:sP'),
				'hasTime' => empty($event['hasNoTime']),
				'location' => isset($event['location']) ? (string)$event['location'] : '',
				'description' => isset($event['status']) ? (string)$event['status'] : ''
			];
		}
		if ( count($events) > 0 ) { array_multisort($timestamps, SORT_DESC, $events); }

		return [
			'source' => 'ship24',
			'status' => self::mapStatus(isset($shipment['statusMilestone']) ? $shipment['statusMilestone'] : ''),
			'carrier' => 0,
			'origin' => !empty($shipment['originCountryCode']) ? strtoupper($shipment['originCountryCode']) : '',
			'destination' => !empty($shipment['destinationCountryCode']) ? strtoupper($shipment['destinationCountryCode']) : '',
			'events' => $events,
			'fullHistory' => true
		];
	}


	/* Date d'un évènement au fuseau demandé : occurrenceDatetime est l'heure locale du transporteur (décalage utcOffset s'il est fourni) */
	private static function _getEventDate($event, $timezone) {

		if ( !empty($event['utcOffset']) ) { $datetime = new DateTime($event['occurrenceDatetime'].$event['utcOffset']); }
		else { $datetime = new DateTime($event['occurrenceDatetime'], new DateTimeZone($timezone)); }
		$datetime->setTimezone(new DateTimeZone($timezone));
		return $datetime;
	}


	/* Correspondance statusMilestone -> statuts attendus par les widgets */
	public static function mapStatus($statusMilestone) {

		switch ( $statusMilestone ) {
			case 'pending':              return 'NotFound';
			case 'info_received':        return 'InfoReceived';
			case 'in_transit':           return 'InTransit';
			case 'out_for_delivery':     return 'OutForDelivery';
			case 'failed_attempt':       return 'DeliveryFailure';
			case 'available_for_pickup': return 'AvailableForPickup';
			case 'delivered':            return 'Delivered';
			case 'exception':            return 'Exception';
			default:                     return 'Unknown';
		}
	}

}
