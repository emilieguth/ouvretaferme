/**
 * L'import des relevés (`CashflowUi::import()`), dans une zone util-drop (`MainDrop`). Choisir ou glisser
 * pose les fichiers dans la liste, rien ne part avant « Importer ».
 *
 * Deux places pour un refus. Celui d'un fichier tombe sur sa ligne, contexte de sa requête : le poids,
 * jugé dès le choix, et ce que le serveur refuse. Celui du lot, le nombre et l'OFX mêlé, tombe sur le
 * champ `statementBatch`, jugé à chaque ajout et à l'envoi. Effacer celui-ci efface aussi les refus des
 * lignes qu'il contient (`Lime.Alert.hideErrors()`) : chaque ligne garde donc les siens
 * (`row.bankErrors`), reposés après chaque jugement du lot.
 */
class BankImport {

	// Les plis de la tête de la page des imports, par compte et par nature : un geste fait depuis une ligne
	// remplace toute la tête (#bank-import-head), et le pli ouvert doit le rester, sans quoi la ligne
	// suivante vient sous le pointeur
	static foldOpen = {};

	static toggleFold(head) {

		const deck = head.closest('.util-deck');

		deck.classList.toggle('util-deck-open');
		this.foldOpen[deck.dataset.fold] = deck.classList.contains('util-deck-open');

	}

	static restoreFold(deck) {

		const isOpen = this.foldOpen[deck.dataset.fold];

		if(isOpen !== undefined) {
			deck.classList.toggle('util-deck-open', isOpen);
		}

	}

	static choose(input) {

		const files = Array.from(input.files);

		// Vidé, le champ accepte à nouveau le même fichier : sans cela, choisir de nouveau un relevé refusé ne déclencherait aucun `change`.
		input.value = '';

		this.add(input.closest('form'), files);

	}

	static drop(event, zone) {

		event.preventDefault();

		MainDrop.leave(zone);
		this.add(zone.closest('form'), Array.from(event.dataTransfer.files));

	}

	static add(form, files) {

		if(files.length === 0 || form.dataset.running === 'yes') {
			return;
		}

		const list = form.querySelector('.util-drop-list');
		const template = form.querySelector('.bank-import-row-template');

		files.forEach(file => {

			const row = template.content.firstElementChild.cloneNode(true);

			const kind = this.isOfx(file) ? 'ofx' : 'pdf';
			row.querySelectorAll('[data-kind]:not([data-kind="'+ kind +'"])').forEach(node => node.remove());
			row.querySelector('.util-drop-name').textContent = file.name;

			row.bankFile = file;
			row.bankErrors = [];

			// Au-delà de la limite de nginx, la requête s'arrête avant PHP et revient sans message : le poids se juge donc ici.
			if(this.isTooBig(form, file)) {
				row.bankErrors.push(['Import::pdfSize', form.dataset.tooBig.replace('{size}', MainDrop.getSize(file.size)), 'statement']);
			}

			row.dataset.state = 'waiting';

			list.append(row);

		});

		this.check(form);
		this.refresh(form);

	}

	static remove(cross) {

		const form = cross.closest('form');

		cross.closest('.util-table-row').remove();

		this.check(form);
		this.refresh(form);

	}

	static isOfx(file) {
		return file.name.toLowerCase().endsWith('.ofx');
	}

	static isTooBig(form, file) {
		return file.name.toLowerCase().endsWith('.pdf') && file.size > parseInt(form.dataset.sizeMax);
	}

	static getRows(form) {
		return Array.from(form.querySelectorAll('.util-drop-list > .util-table-row'));
	}

	// Les relevés qui partiront à « Importer » : ni refusés, ni déjà déposés.
	static getWaiting(form) {
		return this.getRows(form).filter(row => row.dataset.state === 'waiting' && row.bankErrors.length === 0);
	}

	/**
	 * Juge le lot sur les relevés qui partiront, puis repose les refus des lignes. Rend `true` quand le
	 * lot peut partir.
	 */
	static check(form) {

		const files = this.getWaiting(form).map(row => row.bankFile);
		const ofx = files.find(file => this.isOfx(file));

		let error = null;

		if(ofx !== undefined && files.length > 1) {
			error = ['Import::ofxBatch', form.dataset.ofxBatch.replace('{name}', ofx.name.encode()), 'statementBatch'];
		} else if(files.length > parseInt(form.dataset.filesMax)) {
			error = ['Import::pdfBatch', form.dataset.tooMany, 'statementBatch'];
		}

		Lime.Alert.showErrors(form.querySelector('.util-drop'), error === null ? [] : [error]);

		form.bankBatchRefused = (error !== null);

		this.getRows(form)
			.filter(row => row.bankErrors.length > 0)
			.forEach(row => Lime.Alert.showErrors(row, row.bankErrors));

		return (error === null);

	}

	/**
	 * Le pied compte les relevés posés et acceptés, ou les fichiers quand un OFX s'y mêle, et un relevé
	 * posé et accepté est reçu (R-42a) : rien d'autre ne l'est avant « Importer ».
	 */
	static refresh(form) {

		const files = this.getRows(form)
			.filter(row => row.bankErrors.length === 0)
			.map(row => row.bankFile);

		MainDrop.count(form.querySelector('.util-drop'), files.length, files.some(file => this.isOfx(file)) ? 'files' : '');
		// « Importer » n'a rien à faire d'un lot refusé, ni d'une liste dont tous les relevés le sont
		MainDrop.refresh(form, files.length > 0, form.dataset.running === 'yes' || form.bankBatchRefused || this.getWaiting(form).length === 0);

	}

	// Les erreurs d'une réponse sont des instructions `errors` du cadriciel.
	static getErrors(json) {

		return (json.__instructions ?? [])
			.filter(([name]) => name === 'js')
			.flatMap(([, instructions]) => instructions)
			.filter(([name]) => name === 'errors')
			.flatMap(([, [errors]]) => errors);

	}

	/**
	 * Les relevés partent un à un, chaque ligne contexte de sa requête. Sans refus, la page des imports ;
	 * avec, la lecture des relevés reçus, et les refus restent sur leurs lignes.
	 */
	static async send(button) {

		const form = button.closest('form');

		if(form.dataset.running === 'yes' || this.check(form) === false) {
			return;
		}

		const rows = this.getWaiting(form);

		if(rows.length === 0) {
			return;
		}

		form.dataset.running = 'yes';
		this.refresh(form);

		const imports = [];
		let refused = false;
		let redirected = false;

		for(const row of rows) {

			row.dataset.state = 'pending';

			const body = new FormData();
			body.append('structure', form.qs('[name="structure"]').value);
			body.append('bankAccount', form.qs('[name="bankAccount"]').value);
			body.append('origin', form.qs('[name="origin"]').value);
			body.append('statement', row.bankFile, row.bankFile.name);
			body.append('batch', rows.length);

			let json = null;

			try {
				json = await new Ajax.Query(row)
					.url(form.getAttribute('action'))
					.body(body)
					.fetch();
			} catch(e) {
				row.bankErrors = [['Import::pdfSent', form.dataset.notSent.replace('{name}', row.bankFile.name.encode()), 'statement']];
			}

			if(json !== null) {

				if(json.statement !== undefined) {
					imports.push(json.statement);
				} else {

					row.bankErrors = this.getErrors(json).map(([name, message]) => [name, message, 'statement']);

					if(row.bankErrors.length === 0) {
						redirected = true;
					}

				}

			}

			row.dataset.state = 'done';

			if(row.bankErrors.length > 0) {
				Lime.Alert.showErrors(row, row.bankErrors);
				refused = true;
			}

		}

		form.dataset.running = 'no';
		this.refresh(form);

		if(refused) {

			if(imports.length > 0 && form.dataset.urlReading !== undefined) {
				new Ajax.Query()
					.method('get')
					.url(form.dataset.urlReading + imports.map(id => '&imports[]='+ id).join(''))
					.fetch();
			}

		} else if(redirected === false) {
			new Ajax.Navigation()
				.url(form.dataset.urlDone)
				.fetch();
		}

	}

}
