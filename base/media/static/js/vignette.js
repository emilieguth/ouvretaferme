/**
 * Une photo de personne qui ne se charge pas laisse voir ses initiales, posées à côté d'elle par
 * UserUi::getVignette() et cachées tant que la photo tient. L'erreur d'une image ne remonte pas : elle
 * s'écoute en capture sur le document. Une image peut avoir échoué avant que ce script soit lu, d'où le
 * passage sur les vignettes de l'écran à chaque réveil.
 */
class MediaVignette {

	static fail(image) {

		const vignette = image.closest('.media-vignette-image');

		if(vignette !== null) {
			vignette.classList.add('media-vignette-failed');
		}

	}

	static checkAll() {

		document.querySelectorAll('.media-vignette-image:not(.media-vignette-failed) > img.media-vignette-photo').forEach(image => {

			if(image.complete && image.naturalWidth === 0) {
				MediaVignette.fail(image);
			}

		});

	}

}

document.addEventListener('error', event => {

	if(event.target instanceof HTMLImageElement && event.target.matches('.media-vignette-photo')) {
		MediaVignette.fail(event.target);
	}

}, true);

document.addEventListener('navigation.wakeup', () => MediaVignette.checkAll());

MediaVignette.checkAll();
