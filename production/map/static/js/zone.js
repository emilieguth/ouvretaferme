if(isTouch()) {

	let zoneEvent = null;
	let zoneScrollY = window.scrollY;

	document.addEventListener('scroll', function() {

		if(zoneScrollY > window.scrollY) {
			qs('#zone-header', node => node.style.top = 0);
		}

		zoneScrollY = window.scrollY;

		if(zoneEvent !== null) {

			clearTimeout(zoneEvent);

		}

		zoneEvent = setTimeout(() => {

			const zone = qs('#zone-content');
			const header = qs('#zone-header');

			if(header === null) {
				return;
			}

			const zoneTop = zone.getBoundingClientRect().top;
			// `--mainSticky` se lit sur la zone, là où la page le compte (root.css). Déclaré longueur, il vient en pixels, mais
			// un navigateur qui ignore `@property` (Firefox avant 128, Safari avant 16.4) le rend tel qu'écrit, en rem, et
			// dans le bac à sable en `calc()`, que `parseFloat()` ne lit pas.
			const value = window.getComputedStyle(zone).getPropertyValue('--mainSticky').trim();
			const sticky = parseFloat(value) * (value.endsWith('rem') ? rem() : 1);

			if(zoneTop < sticky) {
				header.style.top = (sticky - zoneTop) +'px';
			} else {
				header.style.top = 0;
			}

			zoneEvent = null;

		}, 250);

	});

}

class MapZone {

	/* L'interrupteur du panneau de création : remise à plus tard, la parcelle a sa surface saisie, et dessinée, celle de son contour */
	static changeLater(input) {

		const later = (input.value === '0');

		MapDrawingEmbedded.changeLater(input, 'zone-create-drawing');

		qs('#zone-create').qsa('[data-zone-area]', node => {

			const typed = (node.dataset.zoneArea === 'typed');

			node.classList.toggle('hide', typed !== later);

			if(typed) {
				node.qsa('input', field => field.disabled = (later === false));
			}

		});

	}

	/* Une parcelle à dessiner maintenant et encore sans contour n'a rien à envoyer : le refus du serveur tomberait sur la surface, que
	   l'écran lit sur le dessin, alors c'est le dessin qu'on désigne */
	static checkDrawing(form) {

		const drawing = form.qs('#zone-create-drawing');

		if(drawing === null) {
			return true;
		}

		const errors = [];

		if(drawing.classList.contains('hide') === false && form.qs('input[name="coordinates"]').disabled) {
			errors.push([drawing.dataset.errorName, drawing.dataset.error, 'coordinates']);
		}

		Lime.Alert.showErrors(form, errors);

		return (errors.length === 0);

	}

	static anchor() {

		const plot = new URLSearchParams(window.location.search).get('plot');

		if(plot === null || plot === '') {
			return;
		}

		const cible = qs('#plot-item-'+ plot) ?? qs('#garden-plot-'+ plot);

		if(cible === null) {
			return;
		}

		this.reveal(cible, 'center');

	}

	// La hauteur de la rangee collante, publiee pour que le bandeau de parcelle
	// vienne se poser dessous au lieu de glisser derriere. Dans un panneau, la rangee
	// colle sous l'en-tete, dont la hauteur varie avec le titre.
	static measureSoilViews() {

		const row = qs('main .soil-views');

		document.documentElement.style.setProperty('--soil-views-height', (row === null) ? '0px' : row.offsetHeight +'px');

		qsa('.panel .soil-views', row => {

			const panel = row.firstParent('.panel');

			panel.style.setProperty('--soil-views-height', row.offsetHeight +'px');
			panel.style.setProperty('--soil-views-top', (panel.qs('.panel-header')?.offsetHeight ?? 0) +'px');

			// Le panneau defile seul : le document ne recoit pas son evenement scroll.
			if(panel.dataset.soilPath === undefined) {
				panel.dataset.soilPath = '';
				panel.addEventListener('scroll', () => MapZonePath.refresh(), {passive: true});
			}

		});

	}

	// Dans la grille des cartes comme sur la toile du Plan, la parcelle n'a pas de boite (display: contents), et
	// scrollIntoView ne la trouve pas : on vise celui de ses jardins qui vient le premier, en haut puis à gauche, la
	// toile les posant librement.
	static getZoneTarget(zone) {

		if(zone === null || zone.getClientRects().length > 0) {
			return zone;
		}

		let target = null;
		let first = null;

		zone.qsa('.plot-wrapper, .garden-plot', plot => {

			const rect = plot.getBoundingClientRect();

			if(
				rect.width > 0 &&
				(first === null || rect.top < first.top || (rect.top === first.top && rect.left < first.left))
			) {
				target = plot;
				first = rect;
			}

		});

		return target;

	}

	// Amène la cible dans la vue sur les deux axes, la page ou le panneau à la verticale et la toile du Plan, qui défile
	// seule, de côté, sans rien bouger quand elle s'y voit déjà. La vue commence sous la rangée collante des onglets, que
	// la marge de défilement de la cible mesure (zone.css), et finit sur la barre du bas. Plus grande que la vue, la
	// cible s'y voit dès que son coin haut et gauche y est.
	static reveal(target, block) {

		const rect = target.getBoundingClientRect();
		const canvas = target.closest('.garden-canvas');
		const panel = target.closest('.panel');
		const bar = qs('#zone-soil-bar');

		const top = ((panel !== null) ? panel.getBoundingClientRect().top : 0) + parseFloat(window.getComputedStyle(target).scrollMarginTop);
		const bottom = (bar !== null && bar.getClientRects().length > 0) ? bar.getBoundingClientRect().top : window.innerHeight;
		const view = (canvas !== null) ?
			canvas.getBoundingClientRect() :
			{left: 0, right: document.documentElement.clientWidth};

		const shown = (
			rect.top >= top &&
			rect.top < bottom &&
			(rect.bottom <= bottom || rect.height > bottom - top) &&
			rect.left >= view.left &&
			rect.left < view.right &&
			(rect.right <= view.right || rect.width > view.right - view.left)
		);

		if(shown) {
			return;
		}

		target.scrollIntoView({
			behavior: 'smooth',
			block: (rect.height > bottom - top) ? 'start' : block,
			inline: (rect.width > view.right - view.left) ? 'start' : 'center'
		});

	}

	static select(zoneId, plotId = undefined) {

		const zoneTarget = qs('#zone-selector [data-zone="'+ zoneId +'"]');

		let location;

		// Le bouton vit dans la rangée des onglets, hors du plan : le chercher sous
		// #zone-container ne le trouvait plus et son libellé restait figé.
		const zoneDropdown = qs('.zone-dropdown');

		if(zoneId === undefined) {

			qsa('[data-wrapper="#zone-container"] .dropdown-item', item => item.classList.toggle('selected', item.dataset.tab === ''));

			location = document.location.href.removeArgument('zone').removeArgument('plot');

			if(zoneDropdown !== null) {
				zoneDropdown.textContent = zoneDropdown.dataset.placeholder;
			}

		} else {

			qsa('[data-wrapper="#zone-container"] .dropdown-item', tab => tab.dataset.zone === zoneTarget.dataset.zone ? tab.classList.add('selected') : tab.classList.remove('selected'));

			location = document.location.href.setArgument('zone', zoneId);
			location = (plotId === undefined) ? location.removeArgument('plot') : location.setArgument('plot', plotId);

			if(zoneDropdown !== null) {

				// Le libellé dit ce qu'on vient de choisir : le jardin s'il est visé,
				// la parcelle sinon.
				const target = (plotId === undefined) ?
					zoneTarget :
					(qs('#zone-selector [data-plot="'+ plotId +'"]') ?? zoneTarget);

				zoneDropdown.textContent = target.dataset.placeholder;

			}

		}

		const panels = [...qsa('#zone-container > .bed-item-wrapper > .tab-panel')];

		if(panels.length > 0) {

			const wanted = (zoneId === undefined) ?
				panels[0].dataset.tab :
				String(zoneId);

			panels.forEach(panel => panel.classList.toggle('selected', panel.dataset.tab === wanted));

		}

		// Au téléphone, le menu est une couche d'historique : le fermer recule d'une entrée puis repose
		// le défilement d'avant l'ouverture. L'adresse et le saut vers la parcelle attendent ce retour,
		// sans quoi l'adresse s'écrit sur l'entrée qu'on quitte et le saut est défait.
		const button = qs('.zone-button[data-dropdown-display="fullscreen"]');

		const closed = (button !== null) ?
			Lime.History.popLayer(button) :
			Lime.Dropdown.purge();

		Promise.resolve(closed).then(() => {

			Lime.History.replaceState(location);

			if(plotId !== undefined || zoneId !== undefined) {

				const target = (plotId === undefined) ?
					this.getZoneTarget(qs('#zone-container .zone-wrapper[data-zone="'+ zoneId +'"]')) :
					(qs('#plot-item-'+ plotId) ?? qs('#garden-plot-'+ plotId));

				if(target !== null) {
					this.reveal(target, (plotId === undefined) ? 'start' : 'center');
				}

			} else {

				const panel = qs('#zone-container')?.firstParent('.panel');

				(panel ?? window).scrollTo(0, 0);

			}

		});

	}

}

// Au défilement, le bouton des parcelles dit celle qu'on est en train de lire et
// le menu la met en évidence. Il ne filtre rien : il reflète.
class MapZonePath {

	static refresh() {

		const label = qs('.zone-dropdown');

		if(label === null) {
			return;
		}

		// La ligne de lecture est sous le bouton, ou sous les onglets collés quand le bouton est dans la barre du bas de la Liste
		const limit = (label.closest('#zone-soil-bar') === null) ?
			label.getBoundingClientRect().bottom :
			(qs('.soil-views')?.getBoundingClientRect().bottom ?? 0);

		let closest = null;
		let distance = null;

		qsa('.plot-wrapper[data-plot]', plot => {

			const box = plot.getBoundingClientRect();

			if(box.height === 0 || box.bottom < limit) {
				return;
			}

			const gap = Math.abs(box.top - limit);

			if(distance === null || gap < distance) {
				distance = gap;
				closest = plot;
			}

		});

		const item = (closest === null) ?
			qs('#zone-selector .dropdown-item[data-tab=""]') :
			(
				qs('#zone-selector .dropdown-item[data-plot="'+ closest.dataset.plot +'"]')
				?? qs('#zone-selector .dropdown-item[data-zone="'+ closest.firstParent('.zone-wrapper')?.dataset.zone +'"]')
			);

		const text = (closest === null || item === null) ?
			label.dataset.placeholder :
			(item.dataset.placeholder ?? label.dataset.placeholder);

		// Les lectures sont faites : n'écrire que ce qui change, chaque écriture remettant en page tout l'écran (368 : 200 ms)
		qsa('#zone-selector .dropdown-item', node => {

			const selected = (node === item);

			if(node.classList.contains('selected') !== selected) {
				node.classList.toggle('selected', selected);
			}

		});

		if(label.textContent !== text) {
			label.textContent = text;
		}

	}

}

window.addEventListener('resize', () => MapZone.measureSoilViews());
document.addEventListener('navigation.wakeup', () => MapZone.measureSoilViews());
MapZone.measureSoilViews();

/* L'envoi du formulaire part d'un écouteur du cadriciel qui arrête la propagation (form.js) : le contrôle se pose sur le clic du bouton,
   que l'Entrée d'un champ déclenche aussi */
document.delegateEventListener('click', '#zone-create [type="submit"]', function(e) {

	if(MapZone.checkDrawing(this.form) === false) {
		e.preventDefault();
	}

});

document.addEventListener('DOMContentLoaded', () => MapZone.anchor());
document.addEventListener('navigation.wakeup', () => MapZone.anchor());

// Le défilement de côté d'une carte ou d'un jardin ne change pas la parcelle qu'on lit
document.delegateEventListener('scroll', 'body', e => {

	if(e.target.matches('.plot-card-scroll, .garden-scroll') === false) {
		MapZonePath.refresh();
	}

});
document.addEventListener('scroll', () => MapZonePath.refresh(), {passive: true});
document.addEventListener('navigation.wakeup', () => MapZonePath.refresh());
