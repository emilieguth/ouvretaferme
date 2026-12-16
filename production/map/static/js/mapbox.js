class MapboxContainer {

	static maps = {};

	container = null;

	constructor(container) {

		this.container = container;

		if(mapboxgl.accessToken === null) {
			mapboxgl.accessToken = mapboxToken;
		}

	}

	create(options) {

		options.container = this.container;

		const create = function() {

			if(options.style === undefined) {
				options.style = 'mapbox://styles/mapbox/outdoors-v11';
			}

			options.attributionControl = false;

			/* Sans projection explicite, mapbox-gl lit celle du style, et les styles v12 comme Standard
			   déclarent le globe, qui bombe la carte aux faibles zooms : épinglée ici, la projection
			   ne dépend plus du style qu'un écran choisit. */
			if(options.projection === undefined) {
				options.projection = 'mercator';
			}

			MapboxContainer.maps[options.container] = new mapboxgl.Map(options);

		};

		if(MapboxContainer.maps[this.container]) {

			MapboxContainer.maps[this.container].on('remove', create);
			MapboxContainer.maps[this.container].remove();

		} else {
			create();
		}

		return MapboxContainer.maps[options.container];

	}

	exists() {

		if(MapboxContainer.maps[this.container] === undefined) {
			return false;
		}

		const node = qs('#'+ this.container);

		if(node === null) {
			delete MapboxContainer.maps[this.container];
			return false;
		} else if(node.classList.contains('mapboxgl-map') === false) {

			MapboxContainer.maps[this.container].remove();
			delete MapboxContainer.maps[this.container];

			return false;

		}

		return true;

	}

	get() {

		if(MapboxContainer.maps[this.container] === undefined) {
			throw 'Not exists';
		} else {
			return MapboxContainer.maps[this.container];
		}

	}

}

/* Le regroupement des repères d'une carte : Mapbox regroupe les points de la source, et la carte pose un repère HTML
   sur chaque point ou groupe à l'écran. Un groupe qu'aucun zoom ne défait plus se liste, dans une bulle au bureau et
   dans la feuille du bas sous 768 px.

   Chaque point porte `lngLat`, `at` (« à <commune> », null sans commune) et `row`, sa ligne dans la liste d'un groupe.
   `at` et `row` arrivent rendus par la page, chaque valeur passée par `encode()` : la liste les pose tels quels.
   La page rend aussi la feuille du bas, d'id celui de la carte suivi de `-sheet`, sauf quand elle pose la liste
   elle-même (`openGroup` de `start()`), et les libellés de la tête de liste (`data-label-place`, `data-label-here`). */
class MapboxCluster {

	// Au-delà, les points d'un groupe sont au même point ou presque, et la carte les liste au lieu de zoomer :
	// la carte s'arrête au zoom où le regroupement s'arrête, sinon des repères au même point s'empileraient de nouveau.
	static MAX_ZOOM = 16;

	// Le repère d'un groupe est celui de Mapbox agrandi, dont la pointe est le point. Sa tête blanche porte deux
	// chiffres à l'échelle courante, et trois à la grande : le texte ne descend pas sous 0,9 rem.
	static GROUP_SCALE = 1.2;
	static GROUP_SCALE_LONG = 1.5;

	// La carte dont la feuille est ouverte, et le repère qui l'a ouverte, où le focus revient quand elle se ferme.
	static sheetMap = null;
	static sheetOpener = null;

	/* `createPoint(point, list)` rend le repère d'un point seul, et ferme `list.popup`, la bulle de liste ouverte, quand
	   il ouvre la sienne. `openRow(point, row)`, quand il est donné, répond au clic d'une ligne de la liste à la place
	   de son lien, que le clic avec Ctrl ou Cmd garde. `openGroup(head, body, opener, keyboard)`, quand il est donné,
	   reçoit sous 768 px la liste d'un groupe à la place de la feuille du bas, pour une carte qui la pose sur elle. La
	   couche transparente ne dessine rien : une source qu'aucune couche n'emploie n'est pas chargée. */
	static start(node, mapbox, points, createPoint, openRow = null, openGroup = null) {

		mapbox.addSource('mapbox-cluster', {
			type: 'geojson',
			data: {
				type: 'FeatureCollection',
				features: points.map((point, index) => ({
					type: 'Feature',
					geometry: {type: 'Point', coordinates: point.lngLat},
					properties: {index: index}
				}))
			},
			cluster: true,
			clusterRadius: 30,
			clusterMaxZoom: this.MAX_ZOOM
		});

		mapbox.addLayer({
			id: 'mapbox-cluster',
			type: 'circle',
			source: 'mapbox-cluster',
			paint: {'circle-opacity': 0, 'circle-radius': 0}
		});

		const source = mapbox.getSource('mapbox-cluster');

		// La bulle de liste ouverte, une seule à la fois sur la carte.
		const list = {popup: null};

		const markers = new Map();
		let markersOnScreen = new Map();

		mapbox.on('render', () => {

			if(mapbox.isSourceLoaded('mapbox-cluster') === false) {
				return;
			}

			const markersNext = new Map();

			mapbox.querySourceFeatures('mapbox-cluster').forEach(feature => {

				const properties = feature.properties;
				const key = properties.cluster ? 'cluster-'+ properties.cluster_id : 'point-'+ properties.index;

				if(markers.has(key) === false) {
					markers.set(key, properties.cluster ?
						this.createGroup(node, mapbox, source, list, points, feature, openRow, openGroup) :
						createPoint(points[properties.index], list));
				}

				markersNext.set(key, markers.get(key));

			});

			markersNext.forEach((marker, key) => {

				if(markersOnScreen.has(key) === false) {
					marker.addTo(mapbox);
				}

			});

			markersOnScreen.forEach((marker, key) => {

				if(markersNext.has(key) === false) {
					marker.remove();
				}

			});

			markersOnScreen = markersNext;

		});

		// Une liste ouverte décrit un groupe à ce zoom : le zoom suivant peut le défaire.
		mapbox.on('zoomstart', () => list.popup?.remove());

	}

	// Le repère compté : celui de Mapbox, agrandi, la tête élargie pour porter le nombre. Un bouton, pour qu'il se
	// prenne au clavier comme à la souris.
	static createGroup(node, mapbox, source, list, points, feature, openRow, openGroup) {

		const count = feature.properties.point_count;

		const element = document.createElement('button');
		element.type = 'button';
		element.className = 'mapbox-cluster-group';
		const scale = (count >= 100) ? this.GROUP_SCALE_LONG : this.GROUP_SCALE;

		element.innerHTML = this.getGroupPin(count, scale);

		element.addEventListener('click', () => {

			const keyboard = element.matches(':focus-visible');
			const clusterId = feature.properties.cluster_id;
			const lngLat = feature.geometry.coordinates;

			source.getClusterExpansionZoom(clusterId, (error, zoom) => {

				if(error) {
					return;
				}

				if(zoom <= mapbox.getMaxZoom()) {

					mapbox.easeTo({center: lngLat, zoom: zoom});

					// Le repère compté disparaît avec le zoom qui défait son groupe : le focus reprend au canevas, d'où
					// la touche Tab mène aux repères qui l'ont remplacé.
					if(keyboard) {
						mapbox.once('moveend', () => mapbox.getCanvas().focus());
					}

					return;

				}

				source.getClusterLeaves(clusterId, count, 0, (error, leaves) => {

					if(error) {
						return;
					}

					const members = leaves.map(leaf => points[leaf.properties.index]);

					if(window.matchMedia('not all and (min-width: 768px)').matches) {

						const body = document.createElement('div');
						body.className = 'util-rows';
						body.innerHTML = this.getRows(members);

						this.bindRows(body, members, openRow);

						if(openGroup === null) {
							this.openSheet(node, this.getHead(node, members), body, element, keyboard);
						} else {
							openGroup(this.getHead(node, members), body, element, keyboard);
						}

					} else {
						this.openList(node, mapbox, list, members, lngLat, scale, keyboard, openRow);
					}

				});

			});

		});

		return new mapboxgl.Marker({
			element: element,
			anchor: 'top',
			offset: [0, -34.5 * scale]
		}).setLngLat(feature.geometry.coordinates);

	}

	// Le repère par défaut de mapboxgl.Marker, dans sa teinte, la tête blanche élargie pour porter le nombre.
	static getGroupPin(count, scale) {

		const width = 27 * scale;
		const height = 41 * scale;

		return '<svg width="'+ width +'" height="'+ height +'" viewBox="0 0 27 41">'+
			'<ellipse cx="13.5" cy="34.8" rx="10.5" ry="5.25" fill="#000" opacity=".12"></ellipse>'+
			'<path fill="#3fb1ce" d="M27 13.5c0 5.57-6.75 13.5-12.25 21-.73 1-1.77 1-2.5 0C6.75 27 0 19.22 0 13.5 0 6.04 6.04 0 13.5 0S27 6.04 27 13.5z"></path>'+
			'<path fill="#000" opacity=".25" d="M13.5 0C6.04 0 0 6.04 0 13.5c0 5.72 6.75 13.5 12.25 21 .73 1 1.77 1 2.5 0C20.25 27 27 19.07 27 13.5 27 6.04 20.96 0 13.5 0zm0 1C20.42 1 26 6.58 26 13.5c0 4.92-6.4 12.62-12.06 20.42-.33.44-.55.44-.88 0C7.4 26.12 1 18.6 1 13.5 1 6.58 6.58 1 13.5 1z"></path>'+
			'<circle cx="13.5" cy="13.5" r="9" fill="#fff"></circle>'+
			'</svg>'+
			'<span class="mapbox-cluster-group-count">'+ count +'</span>';

	}

	// La tête nomme la commune quand tous les points du groupe en sont, et dit « ici » sinon.
	static getHead(node, members) {

		const at = members[0].at;
		const same = (at !== null && members.every(member => member.at === at));

		return same ?
			node.dataset.labelPlace.replace('{value}', members.length).replace('{at}', at) :
			node.dataset.labelHere.replace('{value}', members.length);

	}

	static getRows(members) {
		return members.map(member => member.row).join('');
	}

	// Chaque ligne de la liste répond par `openRow()` à la place de son lien. La navigation ajax du cadriciel écoute
	// le document à la capture, avant la ligne : `data-ajax-navigation="never"` la retire du lien, et la ligne arrête
	// elle-même la navigation du navigateur, sauf au clic avec Ctrl ou Cmd.
	static bindRows(container, members, openRow) {

		if(openRow === null) {
			return;
		}

		Array.from(container.children).forEach((row, index) => {

			row.dataset.ajaxNavigation = 'never';

			row.addEventListener('click', event => {

				if(event.ctrlKey || event.metaKey) {
					return;
				}

				event.preventDefault();

				openRow(members[index], row);

			});

		});

	}

	// La bulle se pose au-dessus de la tête du repère compté. Quand la carte n'a pas la place au-dessus du groupe pour
	// toute la liste, elle glisse vers le bas jusqu'à l'avoir, sans changer de zoom ; au-delà de sa hauteur, la liste
	// défile sous la tête. Toutes les mesures d'abord, puis le déplacement et la hauteur.
	static openList(node, mapbox, list, members, lngLat, scale, keyboard, openRow) {

		// La pointe est à 34,5 px sous le haut de la tête, à l'échelle 1 : la bulle se pose 2 px au-dessus d'elle.
		const offset = Math.round(34.5 * scale) + 2;

		const content = document.createElement('div');
		content.className = 'mapbox-cluster-list';
		content.innerHTML = '<h4></h4><div class="util-rows util-rows-flush mapbox-cluster-list-rows"></div>';
		content.firstChild.innerHTML = this.getHead(node, members);
		content.lastChild.innerHTML = this.getRows(members);

		this.bindRows(content.lastChild, members, openRow);

		list.popup?.remove();
		list.popup = new mapboxgl.Popup({
			anchor: 'bottom',
			offset: offset,
			maxWidth: '320px',
			focusAfterOpen: false
		})
			.setLngLat(lngLat)
			.setDOMContent(content)
			.addTo(mapbox);

		const margin = 10;
		const y = mapbox.project(lngLat).y;
		const height = node.offsetHeight;
		const bubble = list.popup.getElement().offsetHeight;
		const rows = content.lastChild.offsetHeight;

		const needed = offset + bubble + margin;
		const target = Math.min(Math.max(y, needed), height - margin);

		if(target > y) {
			mapbox.panBy([0, y - target], {duration: 0});
		}

		// La pointe ne remonte jamais : là où elle se pose, au-dessus d'elle, est toute la place de la bulle.
		const room = Math.max(y, target);

		if(needed > room) {
			content.lastChild.style.maxHeight = (rows - (needed - room)) +'px';
		}

		if(keyboard) {
			content.querySelector('a').focus();
		}

	}

	/* La feuille du bas de la carte, sa tête et son corps fournis : la liste d'un groupe, ou ce qu'une page y pose
	   (la mini-fiche d'une ferme). `head` arrive rendu et encodé par la page, `body` est un nœud. */
	static openSheet(node, head, body, opener, keyboard) {

		const sheet = document.getElementById(node.id +'-sheet');

		sheet.querySelector('.util-sheet-head h4').innerHTML = head;
		sheet.querySelector('.util-sheet-body').replaceChildren(body);

		// Un lien de la feuille qui quitte la carte la ferme avant, sinon la page suivante resterait bloquée. Une ligne
		// que `openRow()` a prise reste sur la carte, et la feuille avec elle.
		sheet.querySelectorAll('.util-sheet-body a').forEach(link => link.addEventListener('click', event => {

			if(event.defaultPrevented === false) {
				this.closeSheet();
			}

		}));

		// Une feuille rouverte par une de ses lignes garde le repère qui l'a ouverte la première fois.
		if(sheet.hidden) {
			this.sheetOpener = opener;
		}

		sheet.hidden = false;
		document.body.classList.add('util-sheet-open');

		this.sheetMap = node.id;
		document.addEventListener('keydown', this.closeSheetOnEscape);

		if(keyboard) {
			sheet.querySelector('.util-sheet-body a')?.focus();
		}

	}

	static closeSheetOnEscape(event) {

		if(event.key === 'Escape') {
			MapboxCluster.closeSheet();
		}

	}

	static closeSheet() {

		const sheet = (this.sheetMap === null) ? null : document.getElementById(this.sheetMap +'-sheet');

		if(sheet === null || sheet.hidden) {
			return;
		}

		sheet.hidden = true;
		document.body.classList.remove('util-sheet-open');
		document.removeEventListener('keydown', this.closeSheetOnEscape);

		// Le focus revient au repère qui a ouvert la feuille, s'il est encore sur la carte.
		if(this.sheetOpener && this.sheetOpener.isConnected) {
			this.sheetOpener.focus();
		}

		this.sheetMap = null;
		this.sheetOpener = null;

	}

}

// Une navigation qui emporte la feuille ouverte n'appelle pas closeSheet() : la page d'arrivée resterait bloquée,
// et Échap fermerait une feuille qui n'existe plus.
document.addEventListener('navigation.wakeup', () => {

	document.body.classList.remove('util-sheet-open');
	document.removeEventListener('keydown', MapboxCluster.closeSheetOnEscape);
	MapboxCluster.sheetMap = null;
	MapboxCluster.sheetOpener = null;

});
