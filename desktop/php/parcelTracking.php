<?php

if (!isConnect('admin')) {
	throw new Exception('{{401 - Accès non autorisé}}');
}

// Déclaration des variables obligatoires
$plugin = plugin::byId('parcelTracking');
sendVarToJS('eqType', $plugin->getId());
sendVarToJS('ship24Enabled', ( config::byKey('ship24ApiKey', 'parcelTracking') != '' ) ? 1 : 0);
sendVarToJS('ship24Quota', config::byKey('ship24Quota', 'parcelTracking'));
$eqLogics = eqLogic::byType($plugin->getId());

?>

<div class="row row-overflow">
	
	<!-- Page d'accueil du plugin -->
	<div class="col-xs-12 eqLogicThumbnailDisplay">
		
		<legend><i class="fas fa-cog"></i> {{Gestion}}</legend>
		<!-- Boutons de gestion du plugin -->
		<div class="eqLogicThumbnailContainer">
			
			<div class="cursor eqLogicAction logoPrimary" style="color:#3a5a7a" data-action="add">
				<i class="fas fa-plus-circle"></i>
				<br>
				<span style="color:#3a5a7a">{{Ajouter}}</span>
			</div>

			<div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf">
				<i class="fas fa-wrench"></i>
				<br>
				<span>{{Configuration}}</span>
			</div>

			<!--Bouton Community-->
			<?php
				// uniquement si on est en version 4.4 ou supérieur
				$jeedomVersion  = jeedom::version() ?? '0';
				$displayInfoValue = version_compare($jeedomVersion, '4.4.0', '>=');
				if ($displayInfoValue) {
					echo '<div class="cursor eqLogicAction warning" data-action="createCommunityPost" title="{{Ouvrir une demande d\'aide sur le forum communautaire}}">';
					echo '<i class="fas fa-ambulance"></i>';
					echo '<span>{{Community}}</span>';
					echo '</div>';
				}
			?>
		</div>

		<legend><i class="fas fa-box"></i> {{Mes colis}}</legend>
		<?php
		if (count($eqLogics) == 0) {
			echo '<br><div class="text-center" style="font-size:1.2em;font-weight:bold;">{{Aucun colis trouvé, cliquer sur "Ajouter" pour commencer}}</div>';
		} else {
			// Champ de recherche
			echo '<div class="input-group" style="margin:5px;">';
			echo '<input class="form-control roundedLeft" placeholder="{{Rechercher}}" id="in_searchEqlogic">';
			echo '<div class="input-group-btn">';
			echo '<a id="bt_resetSearch" class="btn" style="width:30px"><i class="fas fa-times"></i></a>';
			echo '<a class="btn roundedRight hidden" id="bt_pluginDisplayAsTable" data-coreSupport="1" data-state="0"><i class="fas fa-grip-lines"></i></a>';
			echo '</div>';
			echo '</div>';
			// Liste des équipements du plugin
			echo '<div class="eqLogicThumbnailContainer">';
			foreach ($eqLogics as $eqLogic) {
				if ( $eqLogic->getConfiguration('eqLogicType') == 'parcel' || $eqLogic->getConfiguration('eqLogicType') == '' ) {
					$opacity = ($eqLogic->getIsEnable()) ? '' : 'disableCard';
					echo '<div class="eqLogicDisplayCard cursor ' . $opacity . '" data-eqLogic_id="' . $eqLogic->getId() . '">';
					echo '<img src="' . $eqLogic->getImage() . '"/>';
					echo '<br>';
					echo '<span class="name">' . $eqLogic->getHumanName(true, true) . '</span>';
					echo '<span class="hiddenAsCard displayTableRight hidden">';
					//echo ($eqLogic->getIsVisible() == 1) ? '<i class="fas fa-eye" title="{{Equipement visible}}"></i>' : '<i class="fas fa-eye-slash" title="{{Equipement non visible}}"></i>';
					echo '</span>';
					echo '</div>';
				}
			}	
			echo '</div>';
		}
		
		/*if (count($eqLogics) == 0) {
			echo '<br><div class="text-center" style="font-size:1.2em;font-weight:bold;">{{Aucun colis trouvé, cliquer sur "Ajouter" pour commencer}}</div>';
		} else {
			// Liste des widgets du plugin
			echo '<legend><i class="fas fa-palette"></i> {{Widget dédié géré par le plugin}}</legend>';
			echo '<div class="eqLogicThumbnailContainer">';
			foreach ($eqLogics as $eqLogic) {
				if ( $eqLogic->getConfiguration('eqLogicType') == 'global' ) {	
					$opacity = ($eqLogic->getIsEnable()) ? '' : 'disableCard';
					echo '<div class="eqLogicDisplayCard cursor ' . $opacity . '" data-eqLogic_id="' . $eqLogic->getId() . '">';
					echo '<img src="' . $eqLogic->getImage() . '"/>';
					echo '<br>';
					echo '<span class="name">' . $eqLogic->getHumanName(true, true) . '</span>';
					echo '<span class="hiddenAsCard displayTableRight hidden">';
					//echo ($eqLogic->getIsVisible() == 1) ? '<i class="fas fa-eye" title="{{Equipement visible}}"></i>' : '<i class="fas fa-eye-slash" title="{{Equipement non visible}}"></i>';
					echo '</span>';
					echo '</div>';
				}
			}
			echo '</div>';
		}*/
		?>
	</div> <!-- /.eqLogicThumbnailDisplay -->


	<!-- Page de présentation de l'équipement -->
	<div class="col-xs-12 eqLogic" style="display: none;">
		
	<!-- barre de gestion de l'équipement -->
		<div class="input-group pull-right" style="display:inline-flex;">
			<span class="input-group-btn">
				<!-- Les balises <a></a> sont volontairement fermées à la ligne suivante pour éviter les espaces entre les boutons. Ne pas modifier -->
				<a class="btn btn-sm btn-default eqLogicAction roundedLeft" data-action="configure"><i class="fas fa-cogs"></i><span class="hidden-xs"> {{Configuration avancée}}</span>
				</a><a class="btn btn-sm btn-default eqLogicAction" data-action="copy"><i class="fas fa-copy"></i><span class="hidden-xs"> {{Dupliquer}}</span>
				</a><a class="btn btn-sm btn-success eqLogicAction" data-action="save"><i class="fas fa-check-circle"></i> {{Sauvegarder}}
				</a><a class="btn btn-sm btn-danger eqLogicAction roundedRight" data-action="remove"><i class="fas fa-minus-circle"></i> {{Supprimer}}
				</a>
			</span>
		</div>

		<!-- Onglets -->
		<ul class="nav nav-tabs" role="tablist">
			<li role="presentation"><a href="#" class="eqLogicAction" aria-controls="home" role="tab" data-toggle="tab" data-action="returnToThumbnailDisplay"><i class="fas fa-arrow-circle-left"></i></a></li>
			<li role="presentation" class="active"><a href="#eqlogictab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-tachometer-alt"></i> {{Equipement}}</a></li>
			<li role="presentation"><a href="#commandtab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-list"></i> {{Commandes}}</a></li>
		</ul>
		
		<div class="tab-content">
			
			<!-- Onglet de configuration de l'équipement -->
			<div role="tabpanel" class="tab-pane active" id="eqlogictab">
				
				<form class="form-horizontal">
					<fieldset>
						
						<!-- Partie gauche de l'onglet "Equipements" -->
						<!-- Paramètres généraux et spécifiques de l'équipement -->
						<div class="col-lg-6">
							<legend><i class="fas fa-wrench"></i> {{Paramètres généraux}}</legend>
							
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Nom de l'équipement}}</label>
								<div class="col-sm-6">
									<input type="text" class="eqLogicAttr form-control" data-l1key="id" style="display:none;">
									<input type="text" class="eqLogicAttr form-control" data-l1key="name" placeholder="{{Nom de l'équipement}}">
								</div>
							</div>
							
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Objet parent}}</label>
								<div class="col-sm-6">
									<select id="sel_object" class="eqLogicAttr form-control" data-l1key="object_id">
										<option value="">{{Aucun}}</option>
										<?php
										$options = '';
										foreach ((jeeObject::buildTree(null, false)) as $object) {
											$options .= '<option value="' . $object->getId() . '">' . str_repeat('&nbsp;&nbsp;', $object->getConfiguration('parentNumber')) . $object->getName() . '</option>';
										}
										echo $options;
										?>
									</select>
								</div>
							</div>
							
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Catégorie}}</label>
								<div class="col-sm-6">
									<?php
									foreach (jeedom::getConfiguration('eqLogic:category') as $key => $value) {
										echo '<label class="checkbox-inline">';
										echo '<input type="checkbox" class="eqLogicAttr" data-l1key="category" data-l2key="' . $key . '" >' . $value['name'];
										echo '</label>';
									}
									?>
								</div>
							</div>
							
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Options}}</label>
								<div class="col-sm-6">
									<label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable">{{Activer}}</label>
									<label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible" style="display:none"></label>
								</div>
							</div>

							<legend id="parcel"><i class="fas fa-cogs"></i> {{Paramètres spécifiques}}</legend>
							
							<div class="form-group" style="display: none;">
								<label class="col-sm-4 control-label">{{Type équipement}}</label>
								<div class="col-sm-6">
									<select id="hidden_sel_type" class="form-control eqLogicAttr" data-l1key="configuration" data-l2key="eqLogicType">
										<option value="parcel">Parcel</option>
										<option value="global">Global</option>
									</select>
								</div>
							</div>

							<div id="parcel" class="form-group">
								<label class="col-sm-4 control-label">{{Numéro de suivi}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Renseignez le numéro de suivi du colis}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="trackingId">
								</div>
							</div>

							<div id="parcel" class="form-group">
								<label class="col-sm-4 control-label"> {{Transporteur}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Optionnel - Choisissez le transporteur utilisé}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<div class="pt-carrier">
										<div class="pt-carrier__fields">
											<div style="position: relative;">
												<i class="fas fa-search" style="position: absolute; left: 10px; top: 10px; pointer-events: none; z-index:5;"></i>
												<input type="text" id="searchCarrier" class="form-control" style="padding-left: 35px !important;" placeholder="{{Rechercher un transporteur (2 caractères minimum)}}">
											</div>
											<select id="sel_carrier" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="carrier">
											<option value="">{{Aucun}}</option>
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
										</div>
										<a class="btn btn-warning cmdAction" id="bt_updateCarrier" title="{{Mettre à jour le transporteur<br/>ATTENTION ! Un premier enregistrement doit obligatoirement déjà avoir été effectué et réussi !}}"><i class="fa fa-pencil-alt"></i></a>
									</div>
									<div id="div_carrierWarning" class="alert alert-warning" style="display: none; margin: 2px 0px 0px 0px;">
										<i class="fas fa-exclamation-triangle"></i> {{Ce transporteur demande un paramètre additionnel (code postal, date d'expédition...) que le plugin ne peut pas transmettre à 17Track : le suivi risque de ne pas aboutir}}<span id="span_carrierWarningShip24">. {{Renseignez une clé API Ship24 dans la configuration du plugin pour le suivre avec son code postal}}</span>
									</div>
								</div>
							</div>

							<div id="div_postalCode" class="form-group" style="display: none;">
								<label class="col-sm-4 control-label">{{Code postal}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Code postal du destinataire demandé par ce transporteur : le colis est suivi via Ship24}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="postalCode" placeholder="{{Code postal du destinataire}}">
								</div>
							</div>

							<div id="parcel" class="form-group">
								<label class="col-sm-4 control-label">{{Suivi}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Source de suivi utilisée au prochain enregistrement}}"></i></sup>
								</label>
								<div class="col-sm-6 pt-field">
									<input type="text" class="form-control pt-field__spacer" tabindex="-1" aria-hidden="true" disabled>
									<div id="div_trackingSource" class="alert alert-info pt-field__content"></div>
								</div>
							</div>

							<div id="div_currentSource" class="form-group" style="display: none;">
								<label class="col-sm-4 control-label">{{Source actuelle}}</label>
								<div class="col-sm-6 pt-field">
									<input type="text" class="form-control pt-field__spacer" tabindex="-1" aria-hidden="true" disabled>
									<div class="pt-field__content"><span id="span_currentSource" class="label label-info" style="font-size: 12px;"></span></div>
								</div>
							</div>

							<div id="parcel" class="form-group">						
									<label class="col-sm-4 control-label help" data-help="{{L'enregistrement est une étape obligatoire pour récupérer les informations du colis depuis les API 17Track }}">{{Actions}}</label>	
									<div class="col-sm-6">
										<a class="btn btn-primary btn-sm cmdAction" id="bt_register"><i class="fas fa-save"></i> {{Enregistrement}}</a>
									</div>	
							</div>
					
						</div>

						<!-- Partie droite de l'onglet "Équipement" -->
						<!-- Affiche un champ de commentaire par défaut mais vous pouvez y mettre ce que vous voulez -->
						<div class="col-lg-6">
							
							<legend id="parcel"><i class="fas fa-info"></i> {{Informations}}</legend>
							
							<div id="parcel" class="form-group">
								<label class="col-sm-4 control-label">{{Commentaire}}</label>
								<div class="col-sm-6">
									<textarea class="form-control eqLogicAttr autogrow" data-l1key="comment"></textarea>
								</div>
							</div>

						</div>

					</fieldset>
				</form>
			</div><!-- /.tabpanel #eqlogictab-->

			<!-- Onglet des commandes de l'équipement -->
			<div role="tabpanel" class="tab-pane" id="commandtab">
				<!--<a class="btn btn-default btn-sm pull-right cmdAction" data-action="add" style="margin-top:5px;"><i class="fas fa-plus-circle"></i> {{Ajouter une commande}}</a>
				<br><br>-->
				<div class="table-responsive">
					<table id="table_cmd" class="table table-bordered table-condensed">
						<thead>
							<tr>
								<th class="hidden-xs" style="min-width:50px;width:70px;">ID</th>
								<th style="min-width:200px;width:350px;">{{Nom}}</th>
								<th>{{Type}}</th>
								<th>{{Logical ID}}</th>
								<th style="min-width:260px;">{{Options}}</th>
								<th>{{Etat}}</th>
								<th style="min-width:80px;width:200px;">{{Actions}}</th>
							</tr>
						</thead>
						<tbody>
						</tbody>
					</table>
				</div>
			</div><!-- /.tabpanel #commandtab-->

		</div><!-- /.tab-content -->

	</div><!-- /.eqLogic -->

</div><!-- /.row row-overflow -->

<style>
	/* Onglet équipement : 2px entre les champs
	*  Le thème ajoute 1px au-dessus de certains champs (liste « Objet parent », bandeau Suivi) : supprimé pour un écart identique partout */
	#eqlogictab .form-group { margin-bottom: 2px; }
	#eqlogictab .form-group .form-control { margin-top: 0px !important; margin-bottom: 0px !important; }

	/* Transporteur : recherche et liste empilées, bouton de mise à jour sur toute la hauteur */
	#eqlogictab .pt-carrier { display: flex; gap: 2px; }
	#eqlogictab .pt-carrier__fields { display: flex; flex: 1; flex-direction: column; gap: 2px; min-width: 0; }
	#eqlogictab .pt-carrier__fields .form-control { margin: 0px !important; }
	#eqlogictab .pt-carrier > .btn { display: flex; flex: none; align-items: center; justify-content: center; height: auto; }

	/* Suivi et Source actuelle : au moins la hauteur d'un champ standard (champ invisible de largeur nulle), contenu centré */
	#eqlogictab .pt-field { display: flex; align-items: stretch; }
	#eqlogictab .pt-field__spacer { flex: none; width: 0px !important; min-width: 0px; margin: 0px !important; padding: 0px !important; border: 0px !important; visibility: hidden; }
	#eqlogictab .pt-field__content { display: flex; flex: 1; align-items: center; min-width: 0; }
	#eqlogictab #div_trackingSource { margin: 0px !important; padding: 4px 10px; line-height: 18px; border: 0px; }
</style>

<!-- Inclusion des fichiers javascript du plugin (dossier, nom_du_fichier, extension_du_fichier, id_du_plugin) -->
<?php include_file('desktop', 'parcelTracking_carrierSearch', 'js', 'parcelTracking'); ?>
<?php include_file('desktop', 'parcelTracking', 'js', 'parcelTracking'); ?>
<!-- Inclusion du fichier javascript du core - NE PAS MODIFIER NI SUPPRIMER -->
<?php include_file('core', 'plugin.template', 'js'); ?>
