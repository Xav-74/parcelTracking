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


/* Permet la réorganisation des commandes dans l'équipement */
$("#table_cmd").sortable({
    
    axis: "y",
    cursor: "move",
    items: ".cmd",
    placeholder: "ui-state-highlight",
    tolerance: "intersect",
    forcePlaceholderSize: true
});


/* Fonction permettant l'affichage des commandes dans l'équipement */
function addCmdToTable(_cmd) {
    
    if (!isset(_cmd)) {
        var _cmd = { configuration: {} }
    }
    if (!isset(_cmd.configuration)) {
        _cmd.configuration = {}
    }
    
    var tr = '<tr class="cmd" data-cmd_id="' + init(_cmd.id) + '">';
	tr += '<td class="hidden-xs" style="width:5%">';
	tr += '<span class="cmdAttr" data-l1key="id"></span>';
	tr += '</td>';
	tr += '<td style="width:20%">';
	tr += '<input class="cmdAttr form-control input-sm" style="width:80%" data-l1key="name" placeholder="{{Nom de la commande}}">';
	tr += '</td>';
	tr += '<td style="width:10%; padding:5px 0px">';
	tr += '<span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span>';
	tr += '<span class="subType" subType="' + init(_cmd.subType) + '"></span>';
	tr += '</td>';
	tr += '<td style="width:20%">';
	tr += '<input class="cmdAttr form-control input-sm" style="width:80%" data-l1key="logicalId" readonly=true>';
	tr += '</td>';
	tr += '<td style="width:10%">';
	if (init(_cmd.type) == 'info') {
		tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isVisible" checked/>{{Afficher}}</label>';
		tr += '</br><label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isHistorized" checked/>{{Historiser}}</label>';
		if (init(_cmd.subType) == 'binary') {
			tr += '</br><label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="display" data-l2key="invertBinary"/>{{Inverser}}</label>';
		}
	}
	if (init(_cmd.type) == 'action') {
		tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isVisible" checked/>{{Afficher}}</label>';
	}
	tr += '</td>';
	tr += '<td style="width:25%">';
	tr += '<span class="cmdAttr" data-l1key="htmlstate" placeholder="{{Valeur}}">';
	tr += '</td>';	
	tr += '<td style="width:10%">';
	if (is_numeric(_cmd.id)) {
		tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fa fa-cogs"></i></a> ';
		tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fa fa-rss"></i> {{Tester}}</a>';
	}
	tr += '<i class="fa fa-minus-circle pull-right cmdAction cursor" data-action="remove" style="margin-top:4px;"></i>';
	tr += '</td>';
	tr += '</tr>';

    $('#table_cmd tbody').append(tr)
    
    var tr = $('#table_cmd tbody tr').last()
    jeedom.eqLogic.buildSelectCmd({
        id: $('.eqLogicAttr[data-l1key=id]').value(),
        filter: { type: 'info' },
        error: function (error) {
        $('#div_alert').showAlert({ message: error.message, level: 'danger' })
        },
        success: function (result) {
        tr.find('.cmdAttr[data-l1key=value]').append(result)
        tr.setValues(_cmd, '.cmdAttr')
        jeedom.cmd.changeType(tr, init(_cmd.subType))
        }
    })
};


/* Source de suivi actuelle du colis affiché : ship24, 17track ou '' si pas encore enregistré */
var currentSource = '';


/* Fonction effectué au moment de l'affichage de l'équipement */
function printEqLogic(_eqLogic) {

	var eqLogicType = document.querySelector('.eqLogicAttr[data-l2key="eqLogicType"]');
	if ( eqLogicType.value === 'global' ) {
		var elements = document.querySelectorAll('#parcel');
		elements.forEach(function(element) {
			element.style.display = 'none';
		});
	}
	else if ( eqLogicType.value === 'parcel' ) {
		var elements = document.querySelectorAll('#parcel');
		elements.forEach(function(element) {
			element.style.display = 'block';
		});
	}
	currentSource = getCurrentSource(_eqLogic);
	checkCarrierParameters();
}


function getCurrentSource(_eqLogic) {

	var configuration = ( _eqLogic && _eqLogic.configuration ) ? _eqLogic.configuration : {};
	if ( configuration.source == 'ship24' ) { return 'ship24'; }
	if ( configuration.trackInfoId ) { return '17track'; }
	return '';
}


/* Transporteur à paramètre additionnel : champ code postal (suivi via Ship24) ou avertissement si aucune clé API Ship24 */
function checkCarrierParameters() {

	var select = document.getElementById('sel_carrier');
	var option = select.options[select.selectedIndex];
	var hasParameters = ( option && option.dataset.parameters ) ? true : false;
	var hasPostalCode = ( option && option.dataset.postalCode ) ? true : false;		// seul paramètre accepté par Ship24
	var viaShip24 = ( hasPostalCode && ship24Enabled == 1 );
	document.getElementById('div_postalCode').style.display = viaShip24 ? '' : 'none';
	document.getElementById('div_carrierWarning').style.display = ( hasParameters && !viaShip24 ) ? '' : 'none';
	document.getElementById('span_carrierWarningShip24').style.display = hasPostalCode ? '' : 'none';
	updateTrackingSource(hasPostalCode);
}


/* Annonce la source de suivi du prochain enregistrement (17Track ou Ship24) et affiche la source actuelle */
function updateTrackingSource(hasPostalCode) {

	var postalCode = document.querySelector('.eqLogicAttr[data-l2key="postalCode"]').value.trim();
	var quota = String(ship24Quota).split(' / ');
	var used = parseInt(quota[0]);
	var limit = parseInt(quota[1]);
	var quotaKnown = ( !isNaN(used) && !isNaN(limit) );
	var quotaReached = ( quotaKnown && used >= limit );
	var quotaText = quotaKnown ? ' <span class="label label-default">' + used + ' / ' + limit + ' {{utilisés}}</span>' : '';
	var level = 'info';
	var message = '';

	if ( hasPostalCode && ship24Enabled == 1 && postalCode == '' ) {
		level = 'warning';
		message = '<i class="fas fa-exclamation-triangle"></i> {{Code postal requis pour un suivi via Ship24 : sinon suivi via 17Track, probablement incomplet}}';
	}
	else if ( hasPostalCode && ship24Enabled == 1 ) {
		if ( currentSource == 'ship24' ) {
			level = 'success';
			message = '{{Suivi assuré par}} : <b>Ship24</b>';
		}
		else if ( quotaReached ) {
			level = 'danger';
			message = '<i class="fas fa-exclamation-triangle"></i> {{Quota Ship24 atteint}} (' + used + ' / ' + limit + ') : {{ce colis sera suivi via 17Track, sans code postal. Suivi probablement incomplet}}';
		}
		else if ( currentSource == '17track' ) {
			level = 'warning';
			message = '{{Bascule vers}} <b>Ship24</b> {{au prochain enregistrement : 1 suivi du quota}}' + quotaText;
		}
		else {
			level = 'success';
			message = '{{Suivi assuré par}} : <b>Ship24</b>. {{L\'enregistrement utilisera 1 suivi du quota}}' + quotaText;
		}
	}
	else if ( currentSource == 'ship24' ) {
		level = 'warning';
		message = '{{Retour vers}} <b>17Track</b> {{au prochain enregistrement}}';
	}
	else { message = '{{Suivi assuré par}} : <b>17Track</b>'; }

	var div = document.getElementById('div_trackingSource');
	div.className = 'alert alert-' + level + ' pt-field__content';
	div.innerHTML = '<span>' + message + '</span>';		// un seul élément dans le conteneur flex : espaces du texte conservés

	var span = document.getElementById('span_currentSource');
	span.className = ( currentSource == 'ship24' ) ? 'label label-success' : 'label label-info';
	span.textContent = ( currentSource == 'ship24' ) ? 'Ship24' : '17Track';
	document.getElementById('div_currentSource').style.display = ( currentSource != '' ) ? '' : 'none';
}


/* Source actuelle renvoyée par l'enregistrement */
function setCurrentSource(result) {

	if ( result && result.Source ) {
		currentSource = result.Source;
		checkCarrierParameters();
	}
}


document.getElementById('sel_carrier').addEventListener('change', checkCarrierParameters);
parcelTrackingCarrierSearch('searchCarrier', 'sel_carrier');
document.querySelector('.eqLogicAttr[data-l2key="postalCode"]').addEventListener('input', checkCarrierParameters);


/* Fonction permettant l'enregistrement du colis chez 17Track */
function register()  {
	
	$('#div_alert').showAlert({message: '{{Enregistrement en cours}}', level: 'warning'});	
	$.ajax({
		type: "POST",
		url: "plugins/parcelTracking/core/ajax/parcelTracking.ajax.php",
		data: {
			action: "register",
			trackingId: $('.eqLogicAttr[data-l2key=trackingId]').value(),
            },
		dataType: 'json',
			error: function (request, status, error) {
			handleAjaxError(request, status, error);
			},
		success: function (data) { 			

			if (data.state != 'ok') {
				$('#div_alert').showAlert({message: '{{Erreur lors de l\'enregistrement du colis}}', level: 'danger'});
				return;
			}
			else  {
				if ( data.result?.Code == 0 && data.result?.Fallback == 'quota_limit_reached' ) {
					$('#div_alert').showAlert({message: '{{Quota Ship24 atteint : colis enregistré et suivi via 17Track, sans code postal}}', level: 'warning'});
				}
				else if ( data.result?.Code == 0 ) {
					$('#div_alert').showAlert({message: '{{Enregistrement terminé avec succès}}', level: 'success'});
				}
				else if ( data.result?.Code == 'quota_limit_reached' ) {
					$('#div_alert').showAlert({message: '{{Quota Ship24 atteint : le suivi Ship24 existant est conservé}}', level: 'warning'});
				}
				else { $('#div_alert').showAlert({message: '{{Erreur lors de l\'enregistrement du colis}} (code '+data.result?.Code+')', level: 'danger'}); }
				setCurrentSource(data.result);
			}
		}
	});
};


/* Fonction permettant la mise à jour de l'enregistrement du colis chez 17Track */
function updateCarrier()  {
	
	$('#div_alert').showAlert({message: '{{Mise à jour en cours}}', level: 'warning'});	
	$.ajax({
		type: "POST",
		url: "plugins/parcelTracking/core/ajax/parcelTracking.ajax.php",
		data: {
			action: "updateCarrier",
			trackingId: $('.eqLogicAttr[data-l2key=trackingId]').value(),
            },
		dataType: 'json',
		error: function (request, status, error) {
			handleAjaxError(request, status, error);
			},
		success: function (data) { 			

			if (data.state != 'ok') {
				$('#div_alert').showAlert({message: '{{Erreur lors de la mise à jour du transporteur}}', level: 'danger'});
				return;
			}
			else  {
				if ( data.result == null ) {
					$('#div_alert').showAlert({message: '{{Colis introuvable dans le compte 17Track : effectuez d\'abord son enregistrement}}', level: 'warning'});
				}
				else if ( data.result.Code == 0 ) {
					$('#div_alert').showAlert({message: '{{Mise à jour du transporteur terminée avec succès}}', level: 'success'});
					setCurrentSource(data.result);
				}
				else { $('#div_alert').showAlert({message: '{{Erreur lors de la mise à jour du transporteur}} (code '+data.result.Code+')', level: 'danger'}); }
			}
		}
	});
};


document.getElementById('bt_register').addEventListener('click', function() {
    var button = document.querySelector('.btn[data-action="save"]');
    button.click();
    setTimeout(register, 2000);
});


document.getElementById('bt_updateCarrier').addEventListener('click', function() {
    var button = document.querySelector('.btn[data-action="save"]');
    button.click();
    setTimeout(updateCarrier, 2000);
});


/* Fonction permettant la création d'un post sur le Community */
document.querySelector('.eqLogicAction[data-action=createCommunityPost]').addEventListener('click', function(event) {
    
	jeedom.plugin.createCommunityPost({
      type: eqType,
      error: function(error) {
        domUtils.hideLoading()
        jeedomUtils.showAlert({
          message: error.message,
          level: 'danger'
        })
      },
      success: function(data) {
        let element = document.createElement('a');
        element.setAttribute('href', data.url);
        element.setAttribute('target', '_blank');
        element.style.display = 'none';
        document.body.appendChild(element);
        element.click();
        document.body.removeChild(element);
      }
    });
    return;
});