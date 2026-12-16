/**
 * Le logo déposé posé en image par StructureUi::getRealLogo() reçoit une taille en pixels entiers, calculée
 * sur ses proportions et le côté de son cadre. Cadré par object-fit, ou borné au cadre par max-width, un
 * logo dont le dessin touche ses bords y prend une taille fractionnaire, et Zen dessine alors sur sa droite
 * un filet qui répète le bord opposé (constaté le 2026-11-26). Le chargement d'une image ne remonte pas : il
 * s'écoute en capture sur le document. Une image peut être chargée avant que ce script soit lu, d'où le
 * passage sur les logos de l'écran à chaque réveil.
 */
class MediaStructureLogoImage {

	static size(image) {

		if(image.naturalWidth === 0 || image.naturalHeight === 0) {
			return;
		}

		// La largeur calculée d'un cadre encore masqué, comme la liste du sélecteur avant son ouverture,
		// se rend déjà en pixels.
		const side = parseFloat(getComputedStyle(image.parentElement).width);

		if(Number.isNaN(side) || side === 0) {
			return;
		}

		const ratio = image.naturalWidth / image.naturalHeight;

		image.style.width = Math.round(ratio >= 1 ? side : side * ratio) +'px';
		image.style.height = Math.round(ratio >= 1 ? side / ratio : side) +'px';
		image.classList.add('structure-logo-image-sized');

	}

	static sizeAll() {

		document.querySelectorAll('img.structure-logo-image:not(.structure-logo-image-sized)').forEach(image => {

			if(image.complete) {
				MediaStructureLogoImage.size(image);
			}

		});

	}

}

document.addEventListener('load', event => {

	if(event.target instanceof HTMLImageElement && event.target.matches('.structure-logo-image')) {
		MediaStructureLogoImage.size(event.target);
	}

}, true);

document.addEventListener('navigation.wakeup', () => MediaStructureLogoImage.sizeAll());

MediaStructureLogoImage.sizeAll();
