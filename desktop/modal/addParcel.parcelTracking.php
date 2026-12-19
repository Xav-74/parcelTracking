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

include_file('core', 'authentification', 'php');

if (!isConnect()) {
    throw new Exception('{{401 - Accès non autorisé}}');
}

$eqLogic = eqLogic::byId(init('eqLogic_id'));
$ship24Enabled = ( config::byKey('ship24ApiKey', 'parcelTracking') != '' ) ? '1' : '0';
$ship24Quota = config::byKey('ship24Quota', 'parcelTracking');

?>

<!-- display: flow-root : la hauteur inclut les blocs flottants, aucun espace ajouté sous le bouton -->
<div class="modal-content" style="display: flow-root;">
    
	<div class="col-sm-12" style="padding: 0px !important; margin-bottom: 5px;">
		<input id="name" type="text" class="form-control" placeholder="{{Nom du colis}}"/>
	</div>
						
	<div class="col-sm-12" style="padding: 0px !important; margin-bottom: 5px;">
		<input id="trackingId" type="text" class="form-control" placeholder="{{Numéro de suivi du colis}}"/>
	</div>

	<div class="col-sm-12" style="padding: 0px !important; margin-bottom: 13px;">
		<div>
			<i class="fas fa-search" style="position: absolute; left: 10px; top: 10px; pointer-events: none; z-index:5;"></i>
			<input type="text" id="searchCarrierModal" class="form-control"  style="padding-left: 35px !important;" placeholder="{{Rechercher un transporteur (2 caractères minimum)}}">
		</div>
		<select id="carrier" class="eqLogicAttr form-control">
			<option value="">{{Aucun transporteur}}</option>
			<?php
				$json = file_get_contents('plugins/parcelTracking/data/apicarrier.all.json');
				$carriers = json_decode($json, true);
				$carriersWithParameters = parcelTracking::getCarriersWithParameters();
				foreach($carriers as $carrier) {
					$attr = isset($carriersWithParameters[$carrier['key']]) ? ' data-parameters="1"' : '';
					if ( isset($carriersWithParameters[$carrier['key']]) && in_array('postal_code', $carriersWithParameters[$carrier['key']]) ) { $attr .= ' data-postal-code="1"'; }
					echo '<option value="'.$carrier['key'].'"'.$attr.'>'.$carrier['_name'].' ('.$carrier['_country_iso'].')'.'</option>';
				}
			?>
		</select>		
		<div id="div_addParcelPostalCode" data-enabled="<?php echo $ship24Enabled; ?>" data-quota="<?php echo htmlspecialchars($ship24Quota); ?>" style="display: none; margin: 5px 0px 0px 0px;">
			<input id="postalCodeModal" type="text" class="form-control" placeholder="{{Code postal du destinataire}}"/>
		</div>
		<div id="div_addParcelCarrierWarning" class="alert alert-warning" style="display: none; margin: 5px 0px 0px 0px;">
			<i class="fas fa-exclamation-triangle"></i> {{Ce transporteur demande un paramètre additionnel (code postal, date d'expédition...) que le plugin ne peut pas transmettre à 17Track : le suivi risque de ne pas aboutir}}<span id="span_addParcelWarningShip24">. {{Renseignez une clé API Ship24 dans la configuration du plugin pour le suivre avec son code postal}}</span>
		</div>
		<div id="div_addParcelSource" class="alert alert-info" style="margin: 5px 0px 0px 0px; padding: 6px 10px;">{{Suivi assuré par}} : <b>17Track</b></div>
	</div>
	
	<div class="col-sm-12" style="padding: 0px !important;">
		<input id="btn_add" type="submit" class="btn btn-primary" style="float: right; width: 125px" value="{{Ajouter}}"/>
	</div>
	
</div>
	
<?php include_file('desktop', 'parcelTracking_carrierSearch', 'js', 'parcelTracking'); ?>

<script>

	parcelTrackingCarrierSearch('searchCarrierModal', 'carrier');
		
	/* Champ code postal et source de suivi (17Track ou Ship24) selon le transporteur choisi */
	function updateAddParcelSource() {
		const select = document.getElementById('carrier');
		const option = select.options[select.selectedIndex];
		const hasParameters = ( option && option.dataset.parameters ) ? true : false;
		const hasPostalCode = ( option && option.dataset.postalCode ) ? true : false;		// seul paramètre accepté par Ship24
		const divPostalCode = document.getElementById('div_addParcelPostalCode');
		const ship24Enabled = ( divPostalCode.dataset.enabled == '1' );
		divPostalCode.style.display = ( hasPostalCode && ship24Enabled ) ? '' : 'none';
		document.getElementById('div_addParcelCarrierWarning').style.display = ( hasParameters && !(hasPostalCode && ship24Enabled) ) ? '' : 'none';
		document.getElementById('span_addParcelWarningShip24').style.display = hasPostalCode ? '' : 'none';

		const quota = String(divPostalCode.dataset.quota).split(' / ');
		const used = parseInt(quota[0]);
		const limit = parseInt(quota[1]);
		const quotaKnown = ( !isNaN(used) && !isNaN(limit) );
		let level = 'info';
		let message = '{{Suivi assuré par}} : <b>17Track</b>';
		if ( hasPostalCode && ship24Enabled && $('#postalCodeModal').val().trim() == '' ) {
			level = 'warning';
			message = '<i class="fas fa-exclamation-triangle"></i> {{Code postal requis pour un suivi via Ship24}}';
		}
		else if ( hasPostalCode && ship24Enabled && quotaKnown && used >= limit ) {
			level = 'danger';
			message = '<i class="fas fa-exclamation-triangle"></i> {{Quota Ship24 atteint}} (' + used + ' / ' + limit + ') : {{ce colis sera suivi via 17Track, sans code postal. Suivi probablement incomplet}}';
		}
		else if ( hasPostalCode && ship24Enabled ) {
			level = 'success';
			message = '{{Suivi assuré par}} : <b>Ship24</b>. {{L\'enregistrement utilisera 1 suivi du quota}}' + ( quotaKnown ? ' <span class="label label-default">' + used + ' / ' + limit + ' {{utilisés}}</span>' : '' );
		}
		const divSource = document.getElementById('div_addParcelSource');
		divSource.className = 'alert alert-' + level;
		divSource.innerHTML = message;

		// Hauteur de la fenêtre modifiée (code postal, avertissement) : fenêtre recentrée
		if ( $('#mod_addParcel').hasClass('ui-dialog-content') )  {
			$('#mod_addParcel').dialog('option', 'position', { my: 'center', at: 'center', of: window });
		}
	}

	document.getElementById('carrier').addEventListener('change', updateAddParcelSource);
	document.getElementById('postalCodeModal').addEventListener('input', updateAddParcelSource);
		
	$('#btn_add').click( function(){
			
		var name = $('#name').val();
		var trackingId = $('#trackingId').val();
		var carrier = $('#carrier').val();
		var postalCode = ( document.getElementById('div_addParcelPostalCode').style.display == 'none' ) ? '' : $('#postalCodeModal').val().trim();
							
		if ( name == '' || trackingId == '' )  {
			$('#div_alert').showAlert({message: '{{Erreur ! Les champs #Nom du colis# et #Numéro de suivi# ne peuvent pas être vides}}', level: 'danger'});
			return;
		}
			
		if ( document.getElementById('div_addParcelPostalCode').style.display != 'none' && postalCode == '' )  {
			$('#div_alert').showAlert({message: '{{Erreur ! Le code postal est obligatoire pour ce transporteur}}', level: 'danger'});
			return;
		}
			
		// Fermeture immédiate : l'enregistrement (création, inscription sur 17Track ou Ship24, rafraichissement des widgets) prend quelques secondes
		$('#btn_add').prop('disabled', true);		// évite un double clic (colis créé deux fois)
		if ( $('#mod_addParcel').hasClass('ui-dialog-content') )  { $('#mod_addParcel').dialog('close'); }
		$('#div_alert').showAlert({message: '{{Ajout du colis en cours...}}', level: 'info'});

		$.ajax({
			type: "POST",
			url: "plugins/parcelTracking/core/ajax/parcelTracking.ajax.php", 
			data: {
				action: "addParcel",
				name: name,
				trackingId: trackingId,
				carrier: carrier,
				postalCode: postalCode,
			},
			dataType: 'json',
			error: function (request, status, error) {
				handleAjaxError(request, status, error);
			},
			success: function (data) { 			
				if (data.state != 'ok') {
					$('#div_alert').showAlert({message: '{{Erreur lors la création du colis}}', level: 'danger'});
					return;
				}
				else  {
					$('#div_alert').showAlert({message: '{{Colis créé}}', level: 'success'});
				}
			},
			complete: function () {
				$('#btn_add').prop('disabled', false);
			}
		})		
			
	});
	
</script>