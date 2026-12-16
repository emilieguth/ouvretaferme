/**
 * Le dépôt d'un document (DA), dans une zone util-drop (`MainDrop`) : les fichiers choisis ou glissés,
 * les photos réduites dans le navigateur à `ExternalSetting::PHOTO_SIZE`, sont listés dans la zone,
 * retirables, puis reposés dans le champ `files[]` que le formulaire poste par la chaîne ajax du
 * cadriciel. Les photos d'un ticket déposé de nouveau (`keep[]`) restent sur le serveur et ne repartent
 * pas : seules les nouvelles pèsent sur l'envoi.
 */
class ExternalDeposit {

	static init(form) {

		// Un formulaire déjà initialisé garde ses photos : un second rendu ne doit pas les perdre
		if(form.externalFiles !== undefined) {
			return;
		}

		form.externalFiles = [];
		form.externalChoice = Promise.resolve();

		form.querySelectorAll('[data-external-file-input]').forEach(input => input.addEventListener('change', () => {

			const files = Array.from(input.files);

			// Vidé, le champ accepte à nouveau le même fichier, comme au dépôt des justificatifs
			input.value = '';

			this.choose(form, files);

		}));

		form.querySelector('.util-drop-list').addEventListener('click', e => {

			const remove = e.target.closest('[data-external-file-remove]');

			if(remove !== null) {
				this.remove(form, remove.closest('[data-external-file]'));
			}

		});

		this.sync(form);

	}

	static drop(event, zone) {

		event.preventDefault();

		MainDrop.leave(zone);
		this.choose(zone.closest('form'), Array.from(event.dataTransfer.files));

	}

	/**
	 * Un choix attend la fin du précédent : la réduction d'une photo est asynchrone, et un PDF choisi
	 * pendant ce temps ne verrait pas encore la photo dans la liste.
	 */
	static choose(form, files) {
		form.externalChoice = form.externalChoice.then(() => this.place(form, files));
	}

	// Tout fichier choisi entre dans la liste, celui qui fait refuser le lot aussi : on le voit, et sa croix lève le refus (R-48)
	static async place(form, files) {

		for(const original of files) {
			this.add(form, await this.reduce(form, original), original.name);
		}

		this.sync(form);

	}

	static add(form, file, name) {

		const kind = this.isPdf(file) ? 'pdf' : (this.isSheet(file) ? 'sheet' : 'photo');

		const row = form.querySelector('[data-external-deposit="row"]').content.firstElementChild.cloneNode(true);
		row.dataset.externalFile = kind;
		row.externalFile = file;
		row.querySelectorAll('[data-kind]:not([data-kind="'+ kind +'"])').forEach(node => node.remove());
		row.querySelector('.util-drop-name').textContent = name;

		form.querySelector('.util-drop-list').append(row);
		form.externalFiles.push(file);

	}

	static isPdf(file) {
		return (file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf'));
	}

	// La feuille de distribution d'AmapJ, en Excel 97, qui se lit seule comme un PDF
	static isSheet(file) {
		return (file.type === 'application/vnd.ms-excel' || file.name.toLowerCase().endsWith('.xls'));
	}

	// Un PDF ou une feuille AmapJ fait à lui seul le document
	static isAlone(form) {
		return (form.querySelector('[data-external-file="pdf"], [data-external-file="sheet"]') !== null);
	}

	static remove(form, row) {

		if(row.externalFile !== undefined) {
			form.externalFiles = form.externalFiles.filter(file => file !== row.externalFile);
		}

		row.remove();

		this.sync(form);

	}

	/**
	 * Juge le lot entier, comme les relevés : un PDF fait à lui seul le document, et le serveur refuse le
	 * mélange. Au-delà de la limite de nginx, la requête s'arrête avant PHP et revient sans message, donc
	 * le poids des fichiers qui partiront se juge ici ; les photos gardées (`keep[]`) restent sur le
	 * serveur et ne pèsent rien. Rend `true` quand le lot peut partir.
	 */
	static check(form) {

		const pdf = this.isAlone(form);
		const size = form.externalFiles.reduce((sum, file) => sum + file.size, 0);

		let error = null;

		if(pdf && form.querySelectorAll('[data-external-file]').length > 1) {
			error = ['Document::files.pdf', form.dataset.pdfAlone, 'files'];
		} else if(size > parseInt(form.dataset.uploadSize)) {
			error = ['Document::files.size', form.dataset.tooBig.replace('{size}', MainDrop.getSize(size)), 'files'];
		}

		Lime.Alert.showErrors(form, error === null ? [] : [error]);

		return (error === null);

	}

	/**
	 * Repose les fichiers choisis dans `files[]`, dans l'ordre de la liste, numérote les photos, gardées
	 * comme nouvelles, puis montre ce que le dépôt permet encore : plus rien pour ajouter un fichier après
	 * un PDF seul, qui fait à lui seul le document. Le pied compte ce qui est posé, et un fichier posé est
	 * reçu (R-42a) : rien ne part avant « Lire le fichier », qui devient « Lire les fichiers » dès qu'il
	 * y en a plusieurs, et qui reste inactif tant que le lot est refusé (R-48).
	 */
	static sync(form) {

		const transfer = new DataTransfer();

		form.querySelectorAll('[data-external-file]').forEach(row => {

			if(row.externalFile !== undefined) {
				transfer.items.add(row.externalFile);
			}

		});

		form.querySelector('[data-external-file-files]').files = transfer.files;

		form.querySelectorAll('[data-external-file="photo"] .util-drop-name').forEach((name, position) => {
			name.textContent = form.dataset.photoLabel.replace('{value}', position + 1);
		});

		const count = form.querySelectorAll('[data-external-file]').length;
		const pdf = this.isAlone(form);

		// Mêlé à des photos, le PDF fait refuser le lot : l'appel reste, le dépôt n'étant pas fini
		form.querySelector('.util-drop-head').classList.toggle('hide', pdf && count === 1);
		form.querySelector('[data-external-deposit="phone"]').classList.toggle('hide', pdf && count === 1);

		form.querySelector('.util-drop-foot [type="submit"]').textContent = (count > 1) ? form.dataset.labelSeveral : form.dataset.labelOne;

		MainDrop.count(form.querySelector('.util-drop'), count, pdf ? 'pdf' : '');
		MainDrop.refresh(form, count > 0, this.check(form) === false);

	}

	/**
	 * La réduction de `MainDrop.reduce()`, rendue en JPEG : `toBlob()` ignore la qualité d'un PNG, qui
	 * grossit en se redessinant (5,1 Mo à 5,8 Mo pour une photo de 2160 × 2880). Un PNG se redessine donc
	 * toujours, sur un fond blanc qui remplace sa transparence, et prend l'extension `.jpg`, sauf s'il
	 * n'est pas réduit et que le JPEG pèse autant ou plus que lui, comme une capture d'écran en aplats ; un JPEG ne
	 * se redessine qu'au-delà de la taille. Le HEIC et le PDF partent tels quels. Le fichier rendu porte
	 * un nom, que `DataTransfer` exige.
	 */
	static async reduce(form, file) {

		if(['image/jpeg', 'image/png'].includes(file.type) === false) {
			return file;
		}

		const max = parseInt(form.dataset.photoSize);

		let bitmap;

		try {
			bitmap = await createImageBitmap(file, {imageOrientation: 'from-image'});
		} catch(e) {
			return file;
		}

		const ratio = Math.min(1, max / Math.max(bitmap.width, bitmap.height));

		if(ratio === 1 && file.type === 'image/jpeg') {
			bitmap.close();
			return file;
		}

		const canvas = document.createElement('canvas');
		canvas.width = Math.round(bitmap.width * ratio);
		canvas.height = Math.round(bitmap.height * ratio);

		const context = canvas.getContext('2d');
		context.fillStyle = '#fff';
		context.fillRect(0, 0, canvas.width, canvas.height);
		context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
		bitmap.close();

		const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', parseInt(form.dataset.photoQuality) / 100));

		if(blob === null || (ratio === 1 && blob.size >= file.size)) {
			return file;
		}

		const name = (file.type === 'image/png') ? file.name.replace(/\.png$/i, '') + '.jpg' : file.name;

		return new File([blob], name, {type: 'image/jpeg'});

	}

}

/**
 * L'étape du client sur la fiche d'un document (B) : « Choisir un autre client » déplie le champ client
 * de l'étape, et choisir un client l'envoie aussitôt, sans bouton à valider.
 */
class ExternalCustomer {

	static unfold(button) {

		const step = button.closest('[data-external-customer]');

		button.closest('.flex-buttons').classList.add('hide');

		const form = step.querySelector('#external-customer');
		form.classList.remove('hide');
		form.querySelector('input:not([type="hidden"])').focus();

	}

}

document.delegateEventListener('autocompleteSelect', '#external-customer', function(e) {

	if(e.detail.value === '') {
		return;
	}

	this.requestSubmit();

});

/**
 * Le produit d'une ligne, choisi dans son champ ou retiré par la roue. Le tableau, rangé par état à
 * l'ouverture, se recharge après chaque geste : la ligne y garde sa place, prend son nouvel état et
 * s'éclaire en vert. Vidé, le champ fait de la ligne un article sans référence de produit, s'il en
 * montrait un, mais seulement après `FREE_DELAY` sans qu'on y revienne : vider pour chercher un autre
 * produit est le cas courant.
 */
class ExternalLine {

	static FREE_DELAY = 3000;

	static timeouts = new WeakMap();

	// L'ordre des lignes à l'écran et la ligne touchée, que le tableau rechargé reprend une fois
	static order = null;
	static touched = null;

	static select(input, value) {

		this.cancel(input);

		if(value !== '') {
			this.associate(input, {product: value});
			return;
		}

		// Vider une recherche à peine tapée ne décide rien
		if(input.dataset.product === '') {
			return;
		}

		this.timeouts.set(input, setTimeout(() => {

			this.timeouts.delete(input);

			// Le tableau a pu se recharger entre-temps, et le champ avec lui
			if(input.isConnected) {
				this.associate(input, {free: 1});
			}

		}, this.FREE_DELAY));

	}

	// Revenir dans le champ, pour taper ou ouvrir la liste, dit qu'on cherche un autre produit
	static cancel(input) {
		clearTimeout(this.timeouts.get(input));
		this.timeouts.delete(input);
	}

	static associate(input, body) {

		const row = input.closest('.external-line');

		this.order = Array.from(row.parentElement.querySelectorAll('[data-external-row]'), node => node.dataset.externalRow);
		this.touched = row.dataset.externalRow;

		new Ajax.Query(row)
			.url(input.dataset.url)
			.body({id: input.dataset.externalLine, ...body})
			.fetch()
			.catch(() => {
				this.order = null;
				this.touched = null;
			});

	}

	static restore(list) {

		if(this.order === null) {
			return;
		}

		const rows = new Map(Array.from(list.querySelectorAll('[data-external-row]'), row => [row.dataset.externalRow, row]));

		this.order
			.filter(id => rows.has(id))
			.forEach(id => list.append(rows.get(id)));

		if(rows.has(this.touched)) {
			MainJuiciness.flash(rows.get(this.touched), 'success');
		}

		this.order = null;
		this.touched = null;

	}

}

document.delegateEventListener('autocompleteSelect', '[data-external-line]', function(e) {
	ExternalLine.select(this, e.detail.value);
});

document.delegateEventListener('focusin', '[data-external-line]', function() {
	ExternalLine.cancel(this);
});

document.delegateEventListener('input', '[data-external-line]', function() {
	ExternalLine.cancel(this);
});

// Le menu ouvert est déplacé hors de sa ligne, qui se retrouve par son identifiant
document.delegateEventListener('click', '[data-external-free]', function() {
	ExternalLine.associate(qs('[data-external-row="'+ this.dataset.externalFree +'"] [data-external-line]'), {free: 1});
});

// Les règlements d'une facture ne se partagent que si elle est payée (R-54)
document.delegateEventListener('change', '#document-import [name="paid"]', function() {
	this.form.querySelectorAll('[data-external-paid]').forEach(node => node.classList.toggle('hide', this.value !== '1'));
});

/**
 * La somme des montants saisis face au total du document (`DocumentUi::getPaymentsTotal()`) : ce qui
 * reste ou ce qui dépasse, et la barre, verte jusqu'au total, rouge au-delà.
 */
class ExternalPayment {

	static recalculate(form) {

		const wrapper = form.querySelector('[data-external-payment-total]');

		let sum = 0.0;

		form.querySelectorAll('[name^="amountIncludingVat"]').forEach(input => {
			if(input.value !== '') {
				sum += parseFloat(input.value);
			}
		});

		sum = Math.round(sum * 100) / 100;

		const total = Number(wrapper.dataset.externalPaymentTotal);
		const rest = Math.round((total - sum) * 100) / 100;

		wrapper.querySelector('[data-external-payment-sum]').innerHTML = this.format(sum);

		let message;

		if(rest > 0) {
			message = wrapper.dataset.rest.replace('@value', this.format(rest));
		} else if(rest < 0) {
			message = wrapper.dataset.over.replace('@value', this.format(-rest));
		} else {
			message = wrapper.dataset.done;
		}

		wrapper.querySelector('[data-external-payment-rest]').innerHTML = message;

		const bar = wrapper.querySelector('[data-external-payment-bar]');
		bar.style.width = (total > 0 ? Math.max(0, Math.min(100, sum / total * 100)) : 0) + '%';
		bar.classList.toggle('bg-success', rest >= 0);
		bar.classList.toggle('bg-danger', rest < 0);

	}

	// La baguette d'un moyen de paiement : le total du document moins ce que les autres moyens portent
	static magic(button) {

		const input = button.closest('.input-group').querySelector('[name^="amountIncludingVat"]');
		const form = input.form;

		let others = 0.0;

		form.querySelectorAll('[name^="amountIncludingVat"]').forEach(node => {
			if(node !== input && node.value !== '') {
				others += parseFloat(node.value);
			}
		});

		const total = Number(form.querySelector('[data-external-payment-total]').dataset.externalPaymentTotal);

		input.value = Math.max(0, Math.round((total - others) * 100) / 100).toFixed(2);

		this.recalculate(form);

	}

	// Le montant comme `TextUi::number()` l'écrit à côté, séparateur des milliers compris
	static format(value) {
		return visibleThousands(value.toLocaleString('fr-FR', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
	}

}

document.delegateEventListener('input', '#document-import [name^="amountIncludingVat"]', function() {
	ExternalPayment.recalculate(this.form);
});

document.delegateEventListener('click', '#document-import [data-external-payment-magic]', function() {
	ExternalPayment.magic(this);
});

class ExternalRead {

	static watch(node, url) {

		const intervalId = setInterval(() => {

			if(document.body.contains(node) === false) {
				clearInterval(intervalId);
				return;
			}

			new Ajax.Query()
				.method('get')
				.url(url)
				.fetch();

		}, 5000);

	}

	static watchWaiting(node, url) {

		const intervalId = setInterval(() => {

			const ids = Array.from(node.querySelectorAll('[data-reading]')).map(row => row.dataset.reading);

			if(document.body.contains(node) === false || ids.length === 0) {
				clearInterval(intervalId);
				return;
			}

			const query = ids.map(id => 'ids[]='+ id).join('&');

			new Ajax.Query()
				.method('get')
				.url(url + (url.includes('?') ? '&' : '?') + query)
				.fetch();

		}, 5000);

	}

}
