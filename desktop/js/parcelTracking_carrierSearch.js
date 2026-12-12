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


/* Recherche de transporteur (page de l'équipement et fenêtre d'ajout d'un colis)
*  Dès 2 caractères, une liste de suggestions s'ouvre sous le champ de recherche : clic ou flèches + Entrée pour choisir.
*  Le <select> reste la valeur enregistrée : la liste ne fait que le renseigner (événement change déclenché).
*  Liste en position fixe pour ne pas être coupée par la fenêtre d'ajout (hauteur fixe, overflow masqué).
*/
var PARCELTRACKING_SEARCH_MIN = 2;
var PARCELTRACKING_SEARCH_MAX = 50;

function parcelTrackingCarrierSearch(inputId, selectId) {

	var input = document.getElementById(inputId);
	var select = document.getElementById(selectId);
	if ( !input || !select || input.dataset.carrierSearch == '1' )  { return; }
	input.dataset.carrierSearch = '1';
	input.setAttribute('autocomplete', 'off');

	var list = document.createElement('ul');
	list.className = 'dropdown-menu';
	list.style.cssText = 'display: none; position: fixed; z-index: 10000; max-height: 260px; overflow-y: auto; margin: 2px 0px 0px 0px;';
	input.parentNode.appendChild(list);

	var options = [];
	var active = -1;

	// Texte comparable : minuscules, sans accents
	function normalize(text) {
		return String(text).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
	}

	function place() {
		var rect = input.getBoundingClientRect();
		list.style.top = rect.bottom + 'px';
		list.style.left = rect.left + 'px';
		list.style.width = rect.width + 'px';
	}

	function close() {
		list.style.display = 'none';
		active = -1;
	}

	function choose(option) {
		select.value = option.value;
		select.dispatchEvent(new Event('change', { bubbles: true }));
		input.value = option.textContent;
		close();
	}

	function highlight(index) {
		var items = list.querySelectorAll('li[data-index]');
		if ( items.length == 0 )  { return; }
		active = ( index + items.length ) % items.length;
		items.forEach(function (item, position) { item.classList.toggle('active', position == active); });
		items[active].scrollIntoView({ block: 'nearest' });
	}

	function addItem(html, index) {
		var item = document.createElement('li');
		if ( index === null )  {
			item.className = 'disabled';
			item.innerHTML = '<a>' + html + '</a>';
		}
		else {
			item.dataset.index = index;
			item.innerHTML = '<a style="cursor: pointer;">' + html + '</a>';
			// mousedown : choix avant la perte du focus du champ de recherche
			item.addEventListener('mousedown', function (event) {
				event.preventDefault();
				choose(options[index]);
			});
		}
		list.appendChild(item);
	}

	function escapeHtml(text) {
		var div = document.createElement('div');
		div.textContent = text;
		return div.innerHTML;
	}

	// Suggestions : début du nom, puis début d'un mot, puis n'importe où dans le nom
	function render() {

		var search = normalize(input.value.trim());
		list.innerHTML = '';
		options = [];
		active = -1;
		if ( search.length < PARCELTRACKING_SEARCH_MIN )  {
			close();
			return;
		}

		var ranks = [ [], [], [] ];
		for ( var i = 0; i < select.options.length; i++ )  {
			var option = select.options[i];
			if ( option.value == '' )  { continue; }
			var text = normalize(option.textContent);
			var position = text.indexOf(search);
			if ( position == 0 )  { ranks[0].push(option); }
			else if ( (' ' + text).indexOf(' ' + search) >= 0 || text.indexOf('(' + search) >= 0 )  { ranks[1].push(option); }
			else if ( position > 0 )  { ranks[2].push(option); }
		}
		var found = ranks[0].concat(ranks[1], ranks[2]);
		options = found.slice(0, PARCELTRACKING_SEARCH_MAX);

		options.forEach(function (option, index) {
			var html = escapeHtml(option.textContent);
			if ( option.dataset.parameters )  {
				html += ' <i class="fas fa-map-pin" style="margin-left: 4px; opacity: 0.7;" title="{{Paramètre additionnel demandé (code postal...)}}"></i>';
			}
			addItem(html, index);
		});
		if ( found.length == 0 )  { addItem('{{Aucun transporteur trouvé}}', null); }
		else if ( found.length > options.length )  { addItem('+ ' + (found.length - options.length) + ' {{autres transporteurs : affinez la recherche}}', null); }

		place();
		list.style.display = 'block';
		if ( options.length == 1 )  { highlight(0); }
	}

	input.addEventListener('input', render);
	input.addEventListener('focus', render);
	input.addEventListener('blur', close);

	input.addEventListener('keydown', function (event) {
		if ( list.style.display == 'none' )  { return; }
		if ( event.key == 'ArrowDown' )  { event.preventDefault(); highlight(active + 1); }
		else if ( event.key == 'ArrowUp' )  { event.preventDefault(); highlight(active - 1); }
		else if ( event.key == 'Enter' )  {
			event.preventDefault();
			if ( active >= 0 )  { choose(options[active]); }
			else if ( options.length == 1 )  { choose(options[0]); }
		}
		else if ( event.key == 'Escape' )  { event.preventDefault(); close(); }
	});

	// Liste en position fixe : suit le champ si la page défile. Écouteurs retirés quand le champ disparaît (fenêtre d'ajout fermée)
	function onScroll() {
		if ( !document.body.contains(input) )  {
			window.removeEventListener('scroll', onScroll, true);
			window.removeEventListener('resize', close);
			return;
		}
		if ( list.style.display != 'none' )  { place(); }
	}
	window.addEventListener('scroll', onScroll, true);
	window.addEventListener('resize', close);
}
