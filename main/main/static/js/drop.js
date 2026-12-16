/**
 * util-drop (`\main\DropUi`) : le survol d'un fichier glissé, et ce que la zone montre selon ce
 * qu'elle a reçu. Ce qui est reçu et ce qui part se compte dans le script de chaque écran, qui le dit
 * à `refresh()` après chaque changement : un dépôt de justificatifs reçoit à la réponse du serveur, un
 * import de vente dès qu'un fichier est posé dans la liste (R-42a).
 */
class MainDrop {

	static over(event, zone) {

		event.preventDefault();
		zone.classList.add('util-drop-over');

	}

	static leave(zone) {
		zone.classList.remove('util-drop-over');
	}

	/**
	 * `container` porte la zone et les grands boutons du téléphone.
	 *
	 * R-42 : un bouton qui choisit des fichiers dit « Ajouter d'autres fichiers » dès qu'un fichier est
	 * reçu. L'appel passe en contour dès que la zone liste un fichier, pour laisser le plein au bouton
	 * qui termine. R-41 : celui-ci reste visible mais inactif tant qu'un fichier part, ou que l'écran
	 * n'a rien à lui faire faire. Un bouton du pied qui choisit des fichiers (un `label`) reste actif :
	 * un fichier ajouté pendant l'envoi part à la suite.
	 */
	static refresh(container, received, inactive) {

		const zone = container.querySelector('.util-drop');
		const filled = (zone.querySelector('.util-drop-list > *, .util-previews > *') !== null);

		container.querySelectorAll('[data-drop-choose]').forEach(label => {
			label.textContent = received ? label.dataset.dropMore : label.dataset.dropChoose;
		});

		zone.querySelectorAll('.util-drop-head [data-drop-primary]').forEach(button => {
			button.classList.toggle('btn-primary', filled === false);
			button.classList.toggle('btn-outline-primary', filled);
		});

		zone.querySelectorAll('.util-drop-foot .btn:not(label)').forEach(button => {

			button.classList.toggle('disabled', inactive);

			// La navigation ajax écoute `a[href]` en capture sur le document avant le garde ci-dessous, et
			// Entrée suit un lien qui a le focus : un lien inactif dépose donc son `href` le temps de l'envoi.
			if(inactive && button.hasAttribute('href')) {
				button.dataset.dropHref = button.getAttribute('href');
				button.removeAttribute('href');
			} else if(inactive === false && button.dataset.dropHref !== undefined) {
				button.setAttribute('href', button.dataset.dropHref);
				delete button.dataset.dropHref;
			}

		});

	}

	/**
	 * Le compte du pied, dans les textes de cette sorte que `DropUi::getFoot()` a posés : un, aucun, ou
	 * le pluriel, qui dit aussi zéro quand la sorte n'a pas de texte pour aucun. Un pied qui n'a pas de
	 * texte pour cette sorte se tait : sous une pile, qui compte les fichiers reçus, le pied ne dit que
	 * les pages d'un justificatif en cours.
	 */
	static count(zone, value, kind = '') {

		zone.querySelectorAll('[data-drop-count]').forEach(node => {

			const texts = JSON.parse(node.dataset.dropCount)[kind];

			if(texts === undefined) {
				node.textContent = '';
				return;
			}

			node.textContent = this.getText(texts, value);

		});

	}

	static getText(texts, value) {

		let text;

		if(value === 1) {
			text = texts.one;
		} else if(value === 0 && texts.none !== undefined) {
			text = texts.none;
		} else {
			text = texts.many;
		}

		return text.replace('{value}', value);

	}

	/**
	 * La pile (`DropUi::getPile()`) : les fichiers reçus s'y empilent sans liste, jusqu'à trois feuilles
	 * dessinées, et le compte saute à chaque nouveau fichier reçu. Dessous, ce qui part
	 * encore. Elle ne paraît qu'avec un fichier reçu ou en cours d'envoi.
	 */
	static pile(zone, received, sending) {

		const pile = zone.querySelector('.util-drop-pile');

		if(pile === null) {
			return;
		}

		pile.classList.toggle('hide', received === 0 && sending === 0);
		pile.dataset.dropPile = Math.max(1, Math.min(received, 3));

		const count = pile.querySelector('.util-drop-pile-count');
		count.textContent = this.getText(JSON.parse(count.dataset.dropTexts), received);

		const before = parseInt(pile.dataset.dropReceived);
		pile.dataset.dropReceived = received;

		// La classe retirée puis reposée rejoue l'animation : la lecture de la largeur force le rendu entre les deux
		if(received > before) {
			count.classList.remove('util-drop-pile-bump');
			void count.offsetWidth;
			count.classList.add('util-drop-pile-bump');
		}

		const node = pile.querySelector('[data-drop-sending]');
		node.textContent = (sending === 0) ? '' : this.getText(JSON.parse(node.dataset.dropSending), sending);

	}

	/**
	 * Une photo JPEG ou PNG plus grande que la taille de lecture est réduite avant l'envoi (R-04b),
	 * l'orientation de la prise de vue appliquée aux pixels. Un HEIC part tel quel, le navigateur ne
	 * sachant pas le lire : le serveur le convertit. Une photo que le navigateur ne sait pas ouvrir
	 * part aussi telle quelle, et le serveur décide.
	 *
	 * Un PNG ne connaît pas de qualité, `toBlob()` l'ignore et une photo réduite peut en ressortir plus
	 * lourde. Au-delà du poids que le serveur stocke, avant ou après réduction, il part donc en JPEG,
	 * sur fond blanc, sous un nom en .jpg. En deçà, il reste un PNG, qui garde net le texte d'une
	 * capture d'écran, et le serveur le recompresse sans perte.
	 *
	 * `settings` porte `photoSize`, `photoWeight` et `photoQuality`, que l'écran qui envoie tient du
	 * serveur, en attributs `data-` comme en objet.
	 */
	static async reduce(settings, file) {

		if(['image/jpeg', 'image/png'].includes(file.type) === false) {
			return file;
		}

		const max = parseInt(settings.photoSize);
		const weightMax = parseInt(settings.photoWeight);

		let bitmap;

		try {
			bitmap = await createImageBitmap(file, {imageOrientation: 'from-image'});
		} catch(e) {
			return file;
		}

		const ratio = Math.min(1, max / Math.max(bitmap.width, bitmap.height));
		const heavy = (file.type === 'image/png' && file.size > weightMax);

		if(ratio === 1 && heavy === false) {
			bitmap.close();
			return file;
		}

		const canvas = document.createElement('canvas');
		canvas.width = Math.round(bitmap.width * ratio);
		canvas.height = Math.round(bitmap.height * ratio);

		const context = canvas.getContext('2d');
		context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);

		bitmap.close();

		const encode = type => new Promise(resolve => canvas.toBlob(resolve, type, parseInt(settings.photoQuality) / 100));

		let blob = heavy ? null : await encode(file.type);

		if(file.type === 'image/png' && (blob === null || blob.size > weightMax)) {

			context.globalCompositeOperation = 'destination-over';
			context.fillStyle = 'white';
			context.fillRect(0, 0, canvas.width, canvas.height);

			blob = await encode('image/jpeg');

			if(blob === null) {
				return file;
			}

			return new File([blob], file.name.replace(/\.png$/i, '') +'.jpg', {type: 'image/jpeg'});

		}

		if(blob === null) {
			return file;
		}

		return new File([blob], file.name, {type: file.type});

	}

	/**
	 * Le poids d'un fichier refusé, en mégaoctets à une décimale, qui remplace `{size}` dans la phrase
	 * que le serveur a écrite pour le navigateur (`\util\TextUi::size('{size}')` par exemple).
	 */
	static getSize(size) {
		return visibleThousands((size / 1024 / 1024).toLocaleString('fr-FR', {maximumFractionDigits: 1}));
	}

}

// Un lien inactif n'arrête pas son `onclick` : la classe ne suffit pas, le clic s'arrête ici, en
// capture, avant d'atteindre le bouton (R-41).
document.delegateEventListener('click', '.util-drop-foot .btn.disabled', e => {

	e.preventDefault();
	e.stopPropagation();

});
