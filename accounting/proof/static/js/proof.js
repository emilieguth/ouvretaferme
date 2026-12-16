/**
 * Le dépôt des justificatifs (`ProofUi::create()`), dans une zone util-drop (`MainDrop`) qui liste les
 * fichiers et porte au pied le compte et le bouton qui termine.
 *
 * Chaque fichier part seul, l'un après l'autre, et sa ligne de la liste dit son état : un refus ne retient pas
 * les autres (CL-33). Le refus s'affiche par la chaîne d'erreur du cadriciel, la ligne servant de
 * contexte à `Ajax.Query` : `Lime.Alert` pose le message dans la cellule d'état
 * (`data-wrapper="content fileName"`) et la classe `form-error` sur la ligne, qui suffit à la compter.
 * Un succès remplace les cellules de la ligne par celles que rend le serveur.
 *
 * Une réponse qui ne dépose rien (413 de nginx, 500, erreur fatale rendue en 200 vide) refuse le
 * seul fichier qui l'a provoquée, et la file continue : le renvoyer en tête de file la bloquerait.
 * Le dépôt se reconnaît à la cellule que rend le serveur (`data-proof`), un refus à la classe
 * `form-error` de la ligne. Une requête restée sans réponse, faute de réseau, arrête la file : ce
 * qui reste est marqué « En attente », et un bouton le renvoie.
 */
class ProofDeposit {

	static next = 0;

	static choose(input) {

		const files = Array.from(input.files);

		// Vidé, le champ accepte à nouveau le même fichier : sans cela, choisir de nouveau un fichier
		// refusé ne déclencherait aucun `change`.
		input.value = '';

		this.add(input.closest('#proof-deposit'), files);

	}

	/**
	 * Le bouton de la zone. Sur un écran tactile, le sélecteur du système a déjà proposé la photo : une
	 * image seule commence un justificatif en cours, qui peut recevoir son verso, que l'image vienne de
	 * l'appareil ou de la galerie. Un PDF ou plusieurs fichiers font un justificatif chacun, comme au
	 * bureau.
	 */
	static pick(input) {

		const files = Array.from(input.files);

		input.value = '';

		this.receive(input.closest('#proof-deposit'), files);

	}

	static receive(deposit, files) {

		if(
			matchMedia('(pointer: coarse)').matches &&
			files.length === 1 &&
			this.getKind(files[0]) === 'image'
		) {
			this.photograph(deposit, files);
		} else {
			this.add(deposit, files);
		}

	}

	// Le dépôt de la fiche ou de la tête de « Mes justificatifs », sur un écran tactile : le panneau de dépôt s'ouvre sur les fichiers choisis.
	static open(input) {

		const files = Array.from(input.files);

		input.value = '';

		if(files.length === 0) {
			return;
		}

		new Ajax.Navigation()
			.url(input.closest('label').dataset.url)
			.fetch()
			.then(() => this.receive(qs('#panel-proof-create #proof-deposit'), files));

	}

	static drop(event, zone) {

		event.preventDefault();

		MainDrop.leave(zone);
		this.add(zone.closest('#proof-deposit'), Array.from(event.dataTransfer.files));

	}

	/**
	 * Un collage (Cmd+V, Ctrl+V) de fichiers copiés ou d'une image suit le chemin d'un dépôt glissé, refus
	 * et réduction compris. Il va à la zone de dépôt du premier plan, celle du panneau ouvert en dernier,
	 * sinon celle de la page, et un panneau sans zone le laisse passer. Sur la page des justificatifs sans
	 * zone, il ouvre le panneau de dépôt de l'écran, celui de la fiche ou celui du dossier ouvert, qui
	 * range dans son dossier. Un collage dans un champ reste au champ.
	 */
	static paste(event) {

		const files = Array.from(event.clipboardData?.files ?? []);

		if(
			files.length === 0 ||
			event.target.closest('input, textarea, [contenteditable]') !== null
		) {
			return;
		}

		const panels = qsa('.panel.open:not(.closing)');
		const front = (panels.length > 0) ? panels[panels.length - 1] : document;
		const deposit = front.querySelector('#proof-deposit');

		if(deposit !== null) {
			event.preventDefault();
			this.add(deposit, files);
			return;
		}

		const link = qs('.proof-deposit-paste');

		if(front !== document || link === null) {
			return;
		}

		event.preventDefault();

		new Ajax.Navigation()
			.url(link.getAttribute('href'))
			.fetch()
			.then(() => this.add(qs('#panel-proof-create #proof-deposit'), files));

	}

	static add(deposit, files) {

		if(files.length === 0) {
			return;
		}

		const list = deposit.querySelector('.util-drop-list');
		const template = deposit.querySelector('.proof-deposit-row-template');

		files.forEach(file => {

			const row = template.content.firstElementChild.cloneNode(true);

			row.dataset.proofDeposit = ++this.next;
			row.dataset.state = 'waiting';
			row.proofFile = file;

			const kind = this.getKind(file);
			row.querySelectorAll('[data-kind]:not([data-kind="'+ kind +'"])').forEach(node => node.remove());

			row.querySelector('.util-drop-name').textContent = file.name;

			list.append(row);

		});

		this.run(deposit);

	}

	// Un fichier qui n'est ni un PDF ni une image sera refusé, et ne prend pas l'icône d'une image.
	static getKind(file) {

		const name = file.name.toLowerCase();

		if(file.type === 'application/pdf' || name.endsWith('.pdf')) {
			return 'pdf';
		}

		if(file.type.startsWith('image/') || name.endsWith('.heic') || name.endsWith('.heif')) {
			return 'image';
		}

		return 'file';

	}

	static resume(button) {
		this.run(button.closest('#proof-deposit'));
	}

	static async run(deposit) {

		if(deposit.dataset.running === 'yes') {
			return;
		}

		deposit.dataset.running = 'yes';
		deposit.querySelectorAll('.proof-deposit-summary').forEach(node => node.remove());
		deposit.querySelectorAll('.proof-deposit-row[data-drop-shown]').forEach(node => delete node.dataset.dropShown);

		this.refresh(deposit);

		let cut = false;
		let row;
		const sent = [];

		// La file se relit à chaque tour : un fichier ajouté pendant l'envoi y entre à la suite.
		while((row = deposit.querySelector('.proof-deposit-row[data-state="waiting"]')) !== null) {

			sent.push(row);

			try {
				await this.send(deposit, row);
			} catch(e) {
				row.dataset.state = 'waiting';
				cut = true;
				break;
			}

			this.refresh(deposit);

		}

		deposit.dataset.running = 'no';

		this.summarize(deposit, cut, sent);
		this.refresh(deposit);

	}

	/**
	 * Ce que l'écran montre, pour que la réponse au dépôt y ajoute la ligne et y recompte les onglets.
	 * Sur l'étagère des dossiers, `tabs` vaut `folders`, que le serveur ne compte pas comme un onglet :
	 * rien ne s'y remplace, et le panneau recharge l'écran à sa fermeture. `recordDeposit` dit si la fiche
	 * porte le dépôt, qu'elle garde quand la réponse la redessine.
	 */
	static getShown() {

		return {
			list: (document.querySelector('#proof-list[data-deposit]') !== null) ? 1 : 0,
			tabs: document.querySelector('#proof-tabs[data-deposit]')?.dataset.deposit ?? '',
			recordDeposit: (document.querySelector('#proof-record .proof-deposit-paste') !== null) ? 1 : 0,
		};

	}

	// Un dépôt fait depuis un dossier y est rangé. Le PHP dit s'il se lit : un dossier fixe ne se lit pas
	// (DO-5), un dossier libre se lit (DL-3).
	static destination(deposit, body) {

		if(deposit.dataset.folder !== undefined) {
			body.append('folder', deposit.dataset.folder);
		}

		if(deposit.dataset.purchase !== undefined) {
			body.append('purchase', 1);
		}

	}

	static isRead(deposit) {

		return (deposit.dataset.read !== undefined);

	}

	static shown(body) {

		Object.entries(this.getShown()).forEach(([name, value]) => body.append(name, value));

	}

	static async send(deposit, row) {

		row.dataset.state = 'pending';

		const file = await MainDrop.reduce(deposit.dataset, row.proofFile);

		// Au-delà de la limite de nginx, la requête s'arrête avant PHP et revient en 413, sans
		// message : le poids se juge donc aussi ici, le serveur gardant le dernier mot.
		if(file.size > parseInt(deposit.dataset.sizeMax)) {

			row.dataset.state = 'done';

			Lime.Alert.showErrors(row, [[
				'File::content.tooBig',
				deposit.dataset.tooBig.replace('{size}', MainDrop.getSize(file.size)),
				'content'
			]]);

			return;

		}

		const body = new FormData();
		body.append('content', file, file.name);
		body.append('fileName', file.name);
		body.append('row', row.dataset.proofDeposit);
		this.destination(deposit, body);
		this.shown(body);

		const query = new Ajax.Query(row)
			.url(deposit.dataset.url)
			.body(body);

		try {
			await query.fetch();
		} catch(e) {

			// Sans statut, aucune réponse n'est arrivée : c'est une coupure. Une réponse en erreur, même
			// sans corps, est jugée ci-dessous comme un dépôt qui n'a pas eu lieu.
			if(query.status === null) {
				throw e;
			}

		}

		if(
			row.querySelector('[data-proof]') === null &&
			row.classList.contains('form-error') === false
		) {

			Lime.Alert.showErrors(row, [[
				'File::content.server',
				deposit.dataset.serverError,
				'content'
			]]);

		}

		// Déposée, la ligne porte les cellules que le serveur a rendues ; refusée, elle garde son message.
		row.dataset.state = 'done';

	}

	// Le bilan se pose entre l'appel et la liste, au-dessus des lignes qu'il compte. Il ne compte que
	// l'envoi qui s'achève : un refus d'un envoi précédent a déjà eu le sien.
	static summarize(deposit, cut, sent) {

		const list = deposit.querySelector('.util-drop-list');

		const refused = sent.filter(row => row.classList.contains('form-error')).length;
		const waiting = deposit.querySelectorAll('.proof-deposit-row[data-state="waiting"]').length;

		if(refused > 0) {
			this.append(list, deposit.querySelector('.proof-deposit-refused-template'), refused);
		}

		if(cut) {

			// La pile ne cache pas ce que la coupure a laissé : chaque fichier à renvoyer se nomme
			deposit.querySelectorAll('.proof-deposit-row[data-state="waiting"]').forEach(node => node.dataset.dropShown = '');

			this.append(list, deposit.querySelector('.proof-deposit-cut-template'), waiting);

		}

	}

	static append(list, template, value) {

		const fragment = template.content.cloneNode(true);

		fragment.querySelectorAll('.proof-deposit-counter').forEach(counter => {
			counter.textContent = (value === 1 ? counter.dataset.singular : counter.dataset.plural).replace('{value}', value);
		});

		list.before(fragment);

	}

	/**
	 * Le justificatif en cours (V1) : chaque photo prise est une page, envoyée dès qu'elle est prise.
	 * La première crée le justificatif, les suivantes attendent sa réponse pour s'y ajouter
	 * (`data-proof`). Sa ligne de la liste reste cachée jusqu'à « Envoyer », qui lance la lecture, et
	 * le panneau fermé avant garde ce qui a été reçu, lu sans requête de plus après le délai
	 * `ProofSetting::READ_DELAY` qui suit la dernière page.
	 */
	static capture(input) {

		const files = Array.from(input.files);

		input.value = '';

		this.photograph(input.closest('#proof-deposit'), files);

	}

	static photograph(deposit, files) {

		if(files.length === 0) {
			return;
		}

		const current = deposit.querySelector('.proof-deposit-current');

		if(current.classList.contains('hide')) {

			current.classList.remove('hide');
			deposit.querySelectorAll(':scope > .util-tiles, :scope > .proof-deposit-help, .util-drop-head').forEach(node => node.classList.add('hide'));

			this.createRow(deposit, current, files[0].name);

		}

		const add = current.querySelector('.util-previews-add');

		files.forEach(file => add.before(ProofPages.create(deposit, file)));

		this.count(deposit);

		if(current.dataset.running !== 'yes') {
			current.sending = this.runPages(deposit, current);
		}

	}

	static createRow(deposit, current, name) {

		const row = deposit.querySelector('.proof-deposit-row-template').content.firstElementChild.cloneNode(true);

		row.dataset.proofDeposit = ++this.next;
		row.dataset.state = 'current';
		row.classList.add('hide');
		row.querySelectorAll('[data-kind]:not([data-kind="image"])').forEach(node => node.remove());
		row.querySelector('.util-drop-name').textContent = name;

		deposit.querySelector('.util-drop-list').append(row);

		current.dataset.row = row.dataset.proofDeposit;
		current.names = {};
		delete current.dataset.proof;

	}

	/**
	 * Les pages partent une à une : chaque réponse remplace la vignette envoyée par celle du serveur,
	 * et la seule page reçue sans nom connu est donc celle qui vient d'arriver. Son nom de fichier est
	 * gardé (`current.names`), le serveur ne le stockant que pour la page 1, dans le nom du
	 * justificatif.
	 *
	 * Une première photo rendue à un justificatif effacé (CL-25) clôt le justificatif en cours : sa
	 * ligne reste « Fichier rendu », et la photo suivante en commence un autre (décision du 2026-10-06).
	 */
	static async runPages(deposit, current) {

		current.dataset.running = 'yes';

		this.refresh(deposit);

		let item;

		while((item = current.querySelector('.util-previews-item[data-state="waiting"]')) !== null) {

			const name = item.proofFile.name;
			const body = new FormData();
			body.append('row', current.dataset.row);
			this.shown(body);

			if(current.dataset.proof === undefined) {
				body.append('fileName', item.proofFile.name);
				body.append('capture', 1);
				this.destination(deposit, body);
				await ProofPages.send(deposit.dataset, item, deposit.dataset.url, body);
			} else {
				body.append('proof', current.dataset.proof);
				body.append('origin', 'deposit');
				await ProofPages.send(deposit.dataset, item, deposit.dataset.urlPage, body);
			}

			current.querySelectorAll('.util-previews-item[data-proof-file]').forEach(node => {
				if(current.names[node.dataset.proofFile] === undefined) {
					current.names[node.dataset.proofFile] = name;
				}
			});

			if(current.dataset.proof === undefined) {

				const row = deposit.querySelector('[data-proof-deposit="'+ current.dataset.row +'"]');

				if(row.dataset.givenBack !== undefined) {

					row.classList.remove('hide');

					this.createRow(deposit, current, '');
					this.forgot(deposit);

					continue;

				}

				const state = row.querySelector('[data-proof]');

				if(state !== null) {
					current.dataset.proof = state.dataset.proof;
				}

			}

			this.count(deposit);

		}

		current.dataset.running = 'no';

		this.refresh(deposit);

	}

	// À quinze pages reçues ou en envoi, « Ajouter une page » laisse place à la limite ; une page refusée ne compte pas.
	static count(deposit) {

		const current = deposit.querySelector('.proof-deposit-current');

		const full = current.querySelectorAll('.util-previews-item:not(.form-error, .util-previews-add)').length >= parseInt(deposit.dataset.maxFiles);

		current.querySelector('.proof-deposit-next').classList.toggle('hide', full);
		current.querySelector('.proof-deposit-full').classList.toggle('hide', full === false);

		this.refresh(deposit);

	}

	/**
	 * « Envoyer » reste inactif tant qu'une page part (R-41), puis le temps de lancer
	 * la lecture.
	 */
	static async finish(button) {

		const deposit = button.closest('#proof-deposit');
		const current = deposit.querySelector('.proof-deposit-current');

		deposit.dataset.reading = 'yes';
		this.refresh(deposit);

		try {

			await current.sending;

			if(
				current.dataset.proof !== undefined &&
				this.isRead(deposit)
			) {

				await new Ajax.Query(current)
					.url(deposit.dataset.urlRead)
					.body({id: current.dataset.proof})
					.fetch();

			}

		} finally {

			delete deposit.dataset.reading;

			// Une lecture qui échoue saute close() : le bouton doit se rallumer quand même
			this.refresh(deposit);

		}

		this.close(deposit, current);

	}

	static close(deposit, current) {

		const row = deposit.querySelector('[data-proof-deposit="'+ current.dataset.row +'"]');

		if(row !== null) {

			if(row.querySelector('[data-proof]') !== null) {
				row.classList.remove('hide');
			} else {
				row.remove();
			}

		}

		current.querySelector('.util-previews').replaceChildren(current.querySelector('.util-previews-add'));
		current.classList.add('hide');

		delete current.dataset.proof;
		delete current.dataset.row;

		deposit.querySelectorAll(':scope > .util-tiles, :scope > .proof-deposit-help, .util-drop-head').forEach(node => node.classList.remove('hide'));

		this.count(deposit);

	}

	/**
	 * Le pied dit ce qui est reçu, ou les pages du justificatif en cours, qu'« Envoyer » clôt à la
	 * place du bouton qui ferme le dépôt. Un fichier refusé ou en cours
	 * d'envoi n'est pas reçu (R-42).
	 *
	 * Les fichiers reçus s'empilent (`MainDrop.pile()`), avec ce qui part encore, et seuls ceux à refaire se
	 * nomment. Au téléphone, la case qui choisit des fichiers laisse ce choix au pied dès que la zone en
	 * liste un, pour que les deux gestes restent ensemble sous la pile ; sur un écran tactile, il ne reste
	 * alors plus de case.
	 */
	static refresh(deposit) {

		const current = deposit.querySelector('.proof-deposit-current');
		const capturing = (current.classList.contains('hide') === false);

		const received = deposit.querySelectorAll('.proof-deposit-row:not(.hide) [data-proof]').length;
		const sending = (deposit.dataset.running === 'yes' || current.dataset.running === 'yes' || deposit.dataset.reading === 'yes');

		const zone = deposit.querySelector('.util-drop');
		const filled = (deposit.querySelector('.util-drop-list > *') !== null);

		deposit.querySelector('.proof-deposit-done').classList.toggle('hide', capturing);
		deposit.querySelector('.proof-deposit-finish').classList.toggle('hide', capturing === false);

		deposit.querySelector('.proof-deposit-choose').classList.toggle('hide', filled);
		deposit.querySelector(':scope > .util-tiles').classList.toggle('hide', capturing || (filled && matchMedia('(pointer: coarse)').matches));

		const pending = (deposit.dataset.running === 'yes') ? deposit.querySelectorAll('.proof-deposit-row:is([data-state="waiting"], [data-state="pending"]):not(.form-error)').length : 0;
		MainDrop.pile(zone, received, pending);

		if(capturing) {
			MainDrop.count(zone, current.querySelectorAll('.util-previews-item:not(.form-error, .util-previews-add)').length, 'pages');
		} else {
			MainDrop.count(zone, received);
		}

		MainDrop.refresh(deposit, received > 0, sending);

	}

	/**
	 * Une page reçue se retire sans confirmation, rien n'étant terminé. Le serveur renumérote les
	 * suivantes ; s'il a supprimé le justificatif avec sa dernière page, il retire aussi sa ligne, et
	 * la page suivante en recommence un.
	 *
	 * Le retrait attend la fin des envois, comme « Envoyer » : retirer la seule page reçue pendant
	 * que la suivante monte supprimerait le justificatif sous elle, et la photo serait refusée.
	 *
	 * Le nom de la page reçue suivante part avec la demande : si la page retirée est la page 1, le
	 * justificatif prend ce nom, comme il prend son type.
	 */
	static async remove(cross) {

		const deposit = cross.closest('#proof-deposit');
		const current = deposit.querySelector('.proof-deposit-current');
		const item = cross.closest('.util-previews-item');

		cross.classList.add('hide');

		await current.sending;

		const body = {id: cross.dataset.id, origin: 'deposit', ...this.getShown()};
		const next = [...current.querySelectorAll('.util-previews-item[data-proof-file]')].find(node => node !== item);

		if(
			next !== undefined &&
			current.names[next.dataset.proofFile] !== undefined
		) {
			body.fileName = current.names[next.dataset.proofFile];
		}

		await new Ajax.Query(item)
			.url(cross.dataset.url)
			.body(body)
			.fetch();

		if(deposit.querySelector('[data-proof-deposit="'+ current.dataset.row +'"]') === null) {
			this.createRow(deposit, current, '');
		}

		this.forgot(deposit);

	}

	// Retirer la seule page fait revenir les deux grands boutons.
	static forgot(deposit) {

		const current = deposit.querySelector('.proof-deposit-current');

		if(current.querySelector('.util-previews-item:not(.util-previews-add)') === null) {
			this.close(deposit, current);
		} else {
			this.count(deposit);
		}

	}

}

/**
 * Les cartes de l'onglet « Dossiers » (`ProofUi::getFolders()`). Un fichier glissé sur une carte ouvre
 * le panneau de dépôt du dossier, puis y entre en file comme s'il y avait été glissé.
 */
class ProofFolder {

	static over(event, folder) {

		event.preventDefault();
		folder.classList.add('proof-folder-over');

	}

	static leave(folder) {
		folder.classList.remove('proof-folder-over');
	}

	static drop(event, folder) {

		event.preventDefault();

		this.leave(folder);

		const files = Array.from(event.dataTransfer.files);

		new Ajax.Navigation()
			.url(folder.dataset.url)
			.fetch()
			.then(() => ProofDeposit.add(qs('#panel-proof-create #proof-deposit'), files));

	}

}

/**
 * Une ligne en lecture lance le guet de sa liste, qui n'en tient qu'un : une ligne insérée par un dépôt
 * le relance s'il s'est arrêté. Toutes les 5 secondes, onglet visible, la liste demande lesquelles sont
 * lues, et s'arrête quand plus aucune ligne n'attend ou qu'elle a quitté la page. Même forme que
 * `ExternalRead.watchWaiting()` (`commercialisation/external/static/js/document.js`).
 */
class ProofList {

	static changeSelection() {

		Batch.changeSelection('#batch-proof', null);

	}

	static hideSelection() {

		Batch.hideSelection('#batch-proof');

	}

	/** La case d'un intertitre coche ou décoche les rangs de son groupe, le `tbody` qui le suit. */
	static toggleGroup(target) {

		CheckboxField.all(target.firstParent('tbody').nextElementSibling, target.checked, '[name="batch[]"]:not(:disabled)');

		this.changeSelection();

	}

	static watch(row, url) {

		const list = row.closest('#proof-list');

		if(list.dataset.watching !== undefined) {
			return;
		}

		list.dataset.watching = '';

		const intervalId = setInterval(() => {

			const ids = Array.from(list.querySelectorAll('[data-reading]')).map(row => row.dataset.reading);

			if(document.body.contains(list) === false || ids.length === 0) {
				clearInterval(intervalId);
				delete list.dataset.watching;
				return;
			}

			if(document.hidden) {
				return;
			}

			const tab = list.dataset.tab;

			new Ajax.Query()
				.method('get')
				.url(url + (url.includes('?') ? '&' : '?') + ids.map(id => 'ids[]=' + id).join('&') + ((tab === undefined) ? '' : '&tab=' + encodeURIComponent(tab)))
				.fetch();

		}, 5000);

	}

}

/**
 * La fiche d'un justificatif en lecture guette sa fin comme la liste : toutes les 5 secondes, onglet
 * visible, elle demande si la lecture est finie, et le serveur la recharge alors. Le guet relit la fiche
 * à chaque tour, que ses actions remplacent, et s'arrête quand elle n'attend plus rien ou a quitté la
 * page.
 */
class ProofRead {

	static intervalId = null;
	static checking = false;

	static watch() {

		if(this.intervalId !== null) {
			return;
		}

		this.intervalId = setInterval(async () => {

			const presentation = document.querySelector('#proof-read-presentation[data-reading]');

			if(presentation === null) {
				clearInterval(this.intervalId);
				this.intervalId = null;
				return;
			}

			if(document.hidden || this.checking) {
				return;
			}

			this.checking = true;

			try {
				await new Ajax.Query()
					.method('get')
					.url(presentation.dataset.reading)
					.fetch();
			} finally {
				this.checking = false;
			}

		}, 5000);

	}

	/**
	 * La flèche de la fiche revient à la page de l'application d'où l'on vient, à la même place (décidé le
	 * 2026-11-16) : `history.back()`, dont `Lime.History` rend le défilement. Seule une entrée posée par
	 * `Lime.History.pushState()` porte un état, et une page de l'application la précède toujours ; sans
	 * état, la fiche a été ouverte seule, depuis un e-mail ou un nouvel onglet, et la flèche suit son adresse.
	 */
	static back(event) {

		const back = event.target.closest('#proof-read-header .util-page-header-back');

		if(
			back === null ||
			history.state === null ||
			event.ctrlKey ||
			event.metaKey
		) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		history.back();

	}

}

/**
 * Les pages d'un justificatif photo (`ProofUi::getPreview()`) : la vignette touchée passe en grand,
 * avec son lien de téléchargement, et « Ajouter des pages » envoie les photos choisies une à une, à
 * la suite, comme le dépôt. Une page refusée, doublon compris, garde sa place sans numéro, avec le
 * message du serveur, et se retire par sa croix sans requête.
 */
class ProofPages {

	static next = 0;

	static select(event, item) {

		if(event.target.closest('.util-previews-remove') !== null) {
			return;
		}

		const pages = item.closest('.proof-pages');

		const open = pages.querySelector('.proof-pages-open');
		open.href = item.dataset.content;
		open.querySelector('img').src = item.dataset.content;

		const line = pages.querySelector('.proof-download-page');
		line.querySelector('a').href = item.dataset.download;
		line.querySelector('a span').textContent = item.dataset.downloadLabel;
		line.querySelector('.color-muted').textContent = item.dataset.weight;

		pages.querySelectorAll('.util-previews-selected').forEach(node => node.classList.remove('util-previews-selected'));
		item.classList.add('util-previews-selected');

	}

	// Une sélection qui dépasserait quinze pages ne garde que les premières photos, et le dit.
	static add(input) {

		const files = Array.from(input.files);

		input.value = '';

		const add = input.closest('.proof-pages-add');
		const grid = add.closest('.proof-pages').querySelector('.util-previews');

		const remaining = parseInt(add.dataset.maxFiles) - grid.querySelectorAll('.util-previews-item:not(.form-error)').length;
		const kept = files.slice(0, Math.max(remaining, 0));

		add.querySelector('.proof-pages-cut').classList.toggle('hide', kept.length === files.length);

		if(kept.length === 0) {
			return;
		}

		grid.classList.remove('hide');

		kept.forEach(file => grid.append(this.create(add, file)));

		// Le serveur remplace « Ajouter des pages » à quinze pages : les réglages se lisent avant.
		if(grid.dataset.running !== 'yes') {
			this.run(Object.assign({}, add.dataset), grid);
		}

	}

	static async run(settings, grid) {

		grid.dataset.running = 'yes';

		let item;

		while((item = grid.querySelector('.util-previews-item[data-state="waiting"]')) !== null) {

			const body = new FormData();
			body.append('proof', settings.proof);
			body.append('origin', 'read');

			await this.send(settings, item, settings.url, body);

		}

		grid.dataset.running = 'no';

	}

	static create(container, file) {

		const item = container.querySelector('.proof-page-template').content.firstElementChild.cloneNode(true);

		item.dataset.proofPage = ++this.next;
		item.dataset.state = 'waiting';
		item.proofFile = file;

		// Un HEIC ne s'affiche pas dans le navigateur : la vignette reste vide jusqu'à la réponse.
		const image = document.createElement('img');
		image.alt = '';
		image.onerror = () => image.remove();
		image.src = URL.createObjectURL(file);

		item.querySelector('.util-preview').append(image);

		return item;

	}

	/**
	 * Reçue, la page est remplacée par celle que rend le serveur ; refusée, elle garde son message.
	 * Une réponse qui n'ajoute rien, ou aucune réponse, la refuse comme le dépôt.
	 */
	static async send(settings, item, url, body) {

		item.dataset.state = 'pending';

		const file = await MainDrop.reduce(settings, item.proofFile);

		if(file.size > parseInt(settings.sizeMax)) {
			this.refuse(item, ['File::content.tooBig', settings.tooBig.replace('{size}', MainDrop.getSize(file.size)), 'content']);
			return;
		}

		body.append('content', file, file.name);
		body.append('page', item.dataset.proofPage);

		if(body.has('fileName')) {
			body.set('fileName', file.name);
		}

		try {
			await new Ajax.Query(item)
				.url(url)
				.body(body)
				.fetch();
		} catch(e) {
		}

		if(item.isConnected === false) {
			return;
		}

		if(item.classList.contains('form-error')) {
			this.refuse(item);
		} else {
			this.refuse(item, ['File::content.server', settings.serverError, 'content']);
		}

	}

	static refuse(item, error = null) {

		if(error !== null) {
			Lime.Alert.showErrors(item, [error]);
		}

		item.dataset.state = 'done';
		item.querySelector('.proof-page-pending').remove();
		item.querySelector('.proof-page-refused').classList.remove('hide');
		item.querySelector('.util-previews-remove').classList.remove('hide');

	}

	static forget(cross) {

		const item = cross.closest('.util-previews-item');
		const deposit = item.closest('#proof-deposit');

		item.remove();

		if(deposit !== null) {
			ProofDeposit.forgot(deposit);
		}

	}

}

/**
 * Une action depuis la liste, la corbeille ou un rattachement : le lien porte le justificatif, la liste
 * porte ce qu'elle montre (onglet, page, recherche, tri), dont le serveur a besoin pour ne renvoyer que
 * ce qui change.
 */
class ProofListQuery extends Ajax.Query {

	static getState() {

		const list = document.querySelector('#proof-list');

		if(list === null) {
			return {};
		}

		const state = {
			tab: list.dataset.tab,
			page: list.dataset.page,
			search: list.dataset.search,
			nature: list.dataset.nature,
			deposit: list.dataset.depositMonth ?? '',
			document: list.dataset.documentMonth ?? '',
			sort: list.dataset.sort
		};

		if(list.dataset.customFolder !== undefined) {
			state.customFolder = list.dataset.customFolder;
		}

		return state;

	}

	body(body) {

		Object.entries(ProofListQuery.getState()).forEach(([key, value]) => body.set(key, value));

		return super.body(body);

	}

}

/**
 * Le rattachement, depuis la fiche du justificatif (`ProofUi::read()`) ou depuis une opération
 * bancaire ou une ligne de caisse (`ProofUi::attach()`).
 *
 * Ce qui est coché se compte dans toutes les tables du formulaire, onglets cachés compris : la fiche
 * le dit dans sa barre de sélection, avec la somme des montants sans leur signe (CL-15), le panneau
 * dans son pied. Une recherche ne remplace que le corps de sa table (`proof:candidates`,
 * `proof:searchCashflow`, `proof:searchCash`) : les lignes cochées sont gardées à part pendant la
 * requête puis remises en tête, pour qu'une recherche ne décoche jamais rien.
 */
class ProofAttach {

	static delay = null;

	static summarize(node) {

		const form = node.closest('form');
		// Une case éteinte, un rattachement que rien ne détache, ne poste rien : elle n'est pas une sélection
		const checked = Array.from(form.querySelectorAll('.proof-candidates input[type="checkbox"]:checked:not(:disabled)'));

		const summary = document.querySelector('.proof-attach-summary[data-form="'+ form.getAttribute('id') +'"]');

		// Un justificatif qui retiendrait une commission dit, seul coché, ce qu'il fait du règlement
		// (`ProofUi::getCommissionAttach()`) : à deux, la commission ne se lit plus
		const text = (checked.length === 1) ?
			summary.dataset.one + (checked[0].dataset.commission ? ' '+ checked[0].dataset.commission : '') :
			summary.dataset.many.replace('{count}', checked.length);

		summary.textContent = text;
		summary.classList.toggle('hide', checked.length === 0);

		// Seul le refus d'un envoi vide se retire : les refus de dépôt du même formulaire restent.
		// hideErrors() ne voit que les descendants du champ, dont la marque se retire donc à part.
		if(checked.length > 0) {

			form.qs('[data-wrapper~="attach"]', wrapper => {
				Lime.Alert.hideErrors(wrapper);
				wrapper.classList.remove('form-error-wrapper');
			});

			// La marque du formulaire garde le bouton d'envoi en rouge tant qu'un refus reste affiché
			if(form.qs('.form-error-wrapper') === null) {
				form.classList.remove('form-error');
			}

		}

		// Le panneau d'une ligne n'offre son bouton qu'avec une ligne à cocher (PA-5).
		const listed = (form.querySelector('.proof-candidates input[type="checkbox"]:not(:disabled)') !== null);
		document.querySelector('.proof-attach-submit[data-form="'+ form.getAttribute('id') +'"]')?.classList.toggle('hide', listed === false);

	}

	/**
	 * Déplie, dans le panneau d'une ligne, la liste des justificatifs que replie une proposition : le
	 * titre reste en vue.
	 */
	static choose(button) {

		const form = button.closest('[data-attach]');

		form.querySelector('.proof-attach-hand').classList.remove('hide');
		form.querySelector('.proof-attach-list')?.classList.remove('hide');
		button.closest('p').remove();

	}

	/**
	 * Les cases des cartes du rapprochement manuel, au téléphone, comme celles de la page des rapprochements
	 * (`Reconciliate.changeSelection()`) : la barre additionne leurs montants, et « Rapprocher » poste chaque case sous
	 * le nom de sa cible, `cashflow[]`, `cash[]` ou `hash[]`, là où Batch les enverrait toutes sous ids[].
	 */
	static changeSelection() {

		Batch.changeSelection('#batch-proof-attach', null, selection => {

			let amount = 0.0;

			selection.forEach(node => {
				amount += parseFloat(node.dataset.batchAmount);
			});

			qs('#batch-proof-attach .batch-item-number', node => node.innerHTML = money(amount, 2));

			qsa('#batch-proof-attach [data-batch-contains~="post"]', node => {

				const values = [];

				selection.filter('[data-batch~="'+ node.dataset.batchTest +'"]').forEach(field => {
					values[values.length] = [field.dataset.batchName, field.value];
				});

				node.setAttribute('data-ajax-body', JSON.stringify(values));

			});

		});

	}

	/**
	 * Au téléphone, une case cochée met les cartes du rapprochement manuel en sélection : un toucher sur une carte,
	 * ses liens compris, coche ou décoche sa case au lieu d'ouvrir ce qu'il ouvre, et seul le chevron ouvre encore
	 * l'élément ; la dernière case décochée rend au toucher son ouverture. Le lien du chevron couvre la carte d'une
	 * table (`util-link-cover`), et il est la cible de tout toucher sur elle : seul le point touché, dans la zone du
	 * chevron, dit s'il le visait. Dans la grille bancaire, il ne couvre que le chevron. Entrée sur le chevron, sans
	 * point touché, l'ouvre. Un glissé (`MainListSwipe`) garde ses gestes : le clic qui suit son relâché, et tout clic tant
	 * qu'une carte reste ouverte sur son plateau, où qu'il tombe, lui reviennent.
	 */
	static tap(event) {

		if((event.target instanceof Element) === false || window.matchMedia('(min-width: 768px)').matches) {
			return;
		}

		const row = event.target.closest('#proof-attach :is(.proof-candidates > tbody > tr, #proof-candidates-cashflow > .util-table-row)');

		if(
			row === null ||
			row.closest('#proof-attach').qs('[name="batch[]"]:checked') === null ||
			event.target.closest('label, .util-list-swipe') !== null ||
			MainListSwipe.swallow ||
			MainListSwipe.open !== null
		) {
			return;
		}

		const check = row.qs('[name="batch[]"]');
		const chevron = row.qs(':is(a.util-link-cover, .bank-cashflow-list-gear > a.util-table-stack-card-only)');

		if(check === null) {
			return;
		}

		if(chevron !== null && event.target.closest('a') === chevron && (event.detail === 0 || this.isNear(chevron, event))) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		check.click();

	}

	// La zone à toucher du chevron, plus grande que son dessin : celle d'un bouton (`--touch-target`), centrée sur lui.
	// Le lien qui couvre la carte le fait par son ::after : sa boîte reste celle du chevron.
	static isNear(node, event) {

		const box = node.getBoundingClientRect();
		const target = parseFloat(window.getComputedStyle(document.documentElement).getPropertyValue('--touch-target'));
		const x = Math.max(0, (target - box.width) / 2);
		const y = Math.max(0, (target - box.height) / 2);

		return (
			event.clientX >= box.left - x && event.clientX <= box.right + x &&
			event.clientY >= box.top - y && event.clientY <= box.bottom + y
		);

	}

	/**
	 * L'adresse d'un élément que le rapprochement manuel ouvre (`ProofUi::getOriginQuery()`) reçoit au clic l'onglet
	 * ouvert, la recherche de chaque onglet et les lignes cochées, qui ne se lisent qu'à cet instant : la flèche de sa
	 * page les rend à la fiche (`ProofUi::urlOrigin()`), qui les reprend (`restore()`).
	 */
	static follow(event) {

		if((event.target instanceof Element) === false) {
			return;
		}

		const link = event.target.closest('#proof-attach a[href*="proofOrigin="]');

		if(link === null) {
			return;
		}

		const attach = link.closest('#proof-attach');
		const url = new URL(link.getAttribute('href'), location.href);

		this.removeState(url);

		const panel = attach.qs('.tab-panel.selected');

		if(panel !== null) {
			url.searchParams.set('proofTab', panel.dataset.tab);
		}

		attach.querySelectorAll('.tab-panel[data-tab] input[type="search"]').forEach(input => {
			if(input.value !== '') {
				url.searchParams.set('proofSearch['+ input.closest('.tab-panel').dataset.tab +']', input.value);
			}
		});

		const names = {'cashflow[]': 'proofCashflow[]', 'cash[]': 'proofCash[]', 'hash[]': 'proofHash[]'};

		attach.querySelectorAll('input[name="batch[]"]:checked').forEach(field => {
			url.searchParams.append(names[field.dataset.batchName], field.value);
		});

		link.setAttribute('href', url.pathname + url.search + url.hash);

	}

	/**
	 * La fiche revenue par la flèche d'un élément ouvert d'ici : l'onglet est déjà celui qu'on avait laissé, et chaque
	 * recherche déjà dans son champ (`ProofUi::getTargets()`). Les recherches se rejouent, puis les lignes qu'on avait
	 * cochées se recochent, parmi celles que les listes proposent encore, et la barre se remet à jour.
	 */
	static async restore(node) {

		const checked = JSON.parse(node.dataset.restore);

		// L'adresse de la fiche ne garde pas l'état repris : un rechargement recocherait des lignes décochées depuis
		const url = new URL(location.href);
		this.removeState(url);

		const address = url.pathname + url.search + url.hash;

		if(document.location.href === document.body.dataset.context) {
			document.body.dataset.context = url.href;
		}

		Lime.History.replaceState(address);

		const names = {cashflow: 'cashflow[]', cash: 'cash[]', operation: 'hash[]'};

		// Un onglet se relit dès qu'il a une recherche ou des lignes à recocher, que la liste par défaut ne porte pas
		// toujours
		for(const input of node.querySelectorAll('.tab-panel[data-tab] input[type="search"]')) {

			const restored = checked[names[input.closest('.tab-panel').dataset.tab]] ?? [];

			if(input.value !== '' || restored.length > 0) {
				await this.find(input, restored);
			}

		}

		node.querySelectorAll('input[name="batch[]"]').forEach(field => {
			if((checked[field.dataset.batchName] ?? []).includes(field.value)) {
				field.checked = true;
			}
		});

		this.changeSelection();

	}

	// Les paramètres de l'état du rapprochement manuel (`CandidateLib::getAttachState()`), hors `proofOrigin`
	static removeState(url) {

		Array.from(url.searchParams.keys())
			.filter(key => key === 'proofTab' || /^proof(Search|Cashflow|Cash|Hash)\[/.test(key))
			.forEach(key => url.searchParams.delete(key));

	}

	static search(input) {

		clearTimeout(this.delay);
		this.delay = setTimeout(() => this.find(input), 300);

	}

	// Entrée lance la recherche aussitôt, au lieu de soumettre le formulaire qui entoure le champ.
	static keep(event, input) {

		if(event.key !== 'Enter') {
			return;
		}

		event.preventDefault();

		clearTimeout(this.delay);
		this.find(input);

	}

	/**
	 * Les cartes cochées de la grille des opérations bancaires restent en tête de celle que la recherche a posée à sa
	 * place, comme les lignes cochées des deux autres onglets. Sans résultat, la réponse pose un texte vide au lieu de
	 * la grille : l'ancienne grille revient alors, réduite à son en-tête et à ses cartes cochées.
	 */
	static keepCards(table, kept, values) {

		if(kept.length === 0) {
			return;
		}

		const grid = document.getElementById(table.id);

		if(grid.querySelector(':scope > .util-table-head') === null) {
			table.querySelectorAll(':scope > :not(.util-table-head)').forEach(node => {
				if(kept.includes(node) === false) {
					node.remove();
				}
			});
			grid.replaceWith(table);
			return;
		}

		grid.querySelectorAll(':scope > .util-table-row').forEach(row => {

			const checkbox = row.querySelector('input[name="batch[]"]');

			if(checkbox !== null && values.includes(checkbox.value)) {
				row.remove();
			}

		});

		grid.querySelector(':scope > .util-table-head').after(...kept);

	}

	// `restored`, les lignes qu'une recherche rejouée au retour sur la fiche doit garder (`restore()`)
	static async find(input, restored = []) {

		const table = input.closest('.input-group').nextElementSibling;
		// Le premier ancêtre qui porte [data-expanded] en enfant direct, cherché sans :has(), que Firefox 115 ESR refuse
		let holder = input.parentElement;
		while(holder.querySelector(':scope > [data-expanded]') === null) {
			holder = holder.parentElement;
		}
		const expanded = holder.querySelector(':scope > [data-expanded]').dataset.expanded;

		// Les opérations bancaires de la fiche sont la grille de la liste des opérations, que la réponse
		// remplace entière, sans aperçu ; ses cartes cochées y reviennent par keepCards().
		const tbody = (table.tagName === 'TABLE') ? table.tBodies[0] : null;

		// Une ligne cochée, ou déjà rattachée même décochée, reste : la recherche ne remplace que les autres.
		const kept = (tbody === null) ?
			Array.from(table.querySelectorAll(':scope > .util-table-row')).filter(row => row.querySelector('input[name="batch[]"]:checked') !== null) :
			Array.from(tbody.rows).filter(row => row.dataset.linked !== undefined || row.querySelector('input[type="checkbox"]:checked') !== null);
		const values = kept.map(row => row.querySelector('input[type="checkbox"]').value);

		// Sans contexte, la requête ne verrouille rien : une frappe pendant la réponse en relance une autre.
		await new Ajax.Query()
			.method('get')
			.url(input.dataset.url +'&search='+ encodeURIComponent(input.value) +'&expanded='+ expanded + restored.map(value => '&kept[]='+ encodeURIComponent(value)).join(''))
			.fetch();

		if(tbody === null) {
			this.keepCards(table, kept, values);
			this.changeSelection();
			return;
		}

		Array.from(tbody.rows).forEach(row => {

			const checkbox = row.querySelector('input[type="checkbox"]');

			if(checkbox !== null && values.includes(checkbox.value)) {
				row.remove();
			}

		});

		if(kept.length > 0) {
			tbody.querySelectorAll('.proof-candidates-empty').forEach(row => row.remove());
			tbody.prepend(...kept);
		}

		// Les cases des cartes de la fiche, au téléphone : la barre se recompte sur celles qui restent
		if(input.closest('#proof-attach') !== null) {
			this.changeSelection();
		}

		// La première ligne devient la ligne regardée. Dans le panneau d'une ligne, une liste vide ne laisse
		// d'aperçu qu'à une proposition (PA-3).
		const form = input.closest('[data-attach="proof"]');

		if(tbody.rows.length > 0) {
			this.show(tbody.rows[0]);
		} else if(form !== null) {
			this.forget(form);
		}

		if(form !== null) {
			this.summarize(form);
		}

	}

	static pick(input) {

		const file = input.files[0];

		// Vidé, le champ accepte à nouveau le même fichier, et ne part pas avec « Rattacher ».
		input.value = '';

		this.deposit(input.closest('.proof-attach-deposit'), file);

	}

	/**
	 * « Déposer un justificatif » d'une opération bancaire ou d'une ligne de caisse (`ProofUi::getDepositInput()`) :
	 * le panneau de rattachement de la ligne s'ouvre sur le fichier choisi, que sa zone de dépôt envoie puis
	 * rattache aussitôt.
	 */
	static open(input) {

		const file = input.files[0];
		const url = input.closest('label').dataset.url;

		input.value = '';

		if(file === undefined) {
			return;
		}

		new Ajax.Navigation()
			.url(url)
			.fetch()
			.then(() => {

				// Une réponse qui aboutit sans ouvrir le panneau n'a pas de zone où déposer
				const deposit = qs('#panel-proof-attach .proof-attach-deposit');

				if(deposit !== null) {
					this.deposit(deposit, file, true);
				}

			});

	}

	static drop(event, zone) {

		event.preventDefault();

		MainDrop.leave(zone);
		this.deposit(zone.closest('.proof-attach-deposit'), event.dataTransfer.files[0]);

	}

	/**
	 * Le dépôt depuis le panneau de rattachement (G4-8) : un fichier, réduit comme depuis la liste, que
	 * `proof:doCreate` rend en ligne cochée en tête de la liste. Il se rattache avec les autres cases.
	 *
	 * Le fichier a sa ligne dans la zone, contexte de la requête comme au dépôt : reçu, il la quitte ;
	 * refusé, elle garde sa raison jusqu'au fichier suivant, qui la retire. Une ligne encore en route
	 * reste, sans quoi son refus n'aurait plus où paraître. « Rattacher » reste inactif pendant l'envoi
	 * (R-41), pour ne pas partir sans le justificatif qui monte.
	 *
	 * `attach` vient de « Déposer un justificatif » (`open()`) : le justificatif reçu part seul, sans les
	 * propositions cochées d'office, que le geste n'a pas demandées. Un rattachement déjà en place garde sa
	 * case, dont le décochage le détacherait.
	 */
	static async deposit(deposit, file, attach = false) {

		if(file === undefined) {
			return;
		}

		const form = deposit.closest('form');
		const submit = document.querySelector('.proof-attach-submit[data-form="'+ form.getAttribute('id') +'"] button');
		const list = deposit.querySelector('.util-drop-list');

		const row = deposit.querySelector('.proof-deposit-row-template').content.firstElementChild.cloneNode(true);

		const kind = ProofDeposit.getKind(file);
		row.querySelectorAll('[data-kind]:not([data-kind="'+ kind +'"])').forEach(node => node.remove());
		row.querySelector('.util-drop-name').textContent = file.name;
		row.dataset.state = 'pending';

		list.querySelectorAll(':scope > :not([data-state="pending"])').forEach(node => node.remove());
		list.append(row);

		// Un second fichier peut partir avant la réponse du premier : « Rattacher » attend les deux
		deposit.sending = (deposit.sending ?? 0) + 1;
		submit?.setAttribute('disabled', 'disabled');

		let proof;

		try {
			proof = await this.send(deposit, row, file);
		} catch(e) {
			row.dataset.state = 'waiting';
			return;
		} finally {

			deposit.sending--;

			if(deposit.sending === 0) {
				submit?.removeAttribute('disabled');
			}

		}

		row.dataset.state = 'done';

		// Le justificatif reçu se retrouve par son id, et non en tête de liste, où un second dépôt parti
		// pendant celui-ci a pu poser le sien. Refusé, la ligne regardée ne change pas, et une réponse qui
		// ne dit rien est un refus du serveur, comme au dépôt.
		const checkbox = (proof === undefined) ? null : form.querySelector('.proof-attach-hand .proof-candidates [name="proof[]"][value="'+ proof +'"]');

		if(checkbox === null) {

			if(row.classList.contains('form-error') === false) {

				Lime.Alert.showErrors(row, [[
					'File::content.server',
					deposit.dataset.serverError,
					'content'
				]]);

			}

			return;

		}

		row.remove();

		const deposited = checkbox.closest('tr');

		this.show(deposited);

		if(attach) {

			form.querySelectorAll('.proof-candidates [name="proof[]"]:checked:not(:disabled)').forEach(other => {

				if(other !== checkbox && other.closest('tr').querySelector('[name="linked[]"]') === null) {
					other.checked = false;
				}

			});

		}

		this.summarize(deposited);

		if(attach) {
			submit?.click();
		}

	}

	static async send(deposit, row, file) {

		const reduced = await MainDrop.reduce(deposit.dataset, file);

		if(reduced.size > parseInt(deposit.dataset.sizeMax)) {

			Lime.Alert.showErrors(row, [[
				'File::content.tooBig',
				deposit.dataset.tooBig.replace('{size}', MainDrop.getSize(reduced.size)),
				'content'
			]]);

			return;

		}

		const body = new FormData();
		body.append('content', reduced, reduced.name);
		body.append('fileName', reduced.name);
		body.append('attach', 1);
		body.append('target', deposit.dataset.target);
		body.append('value', deposit.dataset.value);

		const query = new Ajax.Query(row)
			.url(deposit.dataset.url)
			.body(body);

		try {
			return (await query.fetch()).proof;
		} catch(e) {

			// Comme dans la liste : sans statut, c'est une coupure ; une réponse en erreur a déjà dit son refus.
			if(query.status === null) {
				throw e;
			}

		}

	}

	static expand(button) {

		const container = button.closest('[data-expanded]');
		container.dataset.expanded = (container.dataset.expanded === '1') ? '0' : '1';

		this.find(container.parentElement.querySelector('input[type="search"]'));

	}

	// La ligne regardée montre son aperçu à côté ; cocher sa case ne fait pas changer de ligne regardée.
	static look(event, row) {

		if(
			event.target.closest('.util-checkbox') !== null ||
			row.classList.contains('proof-candidates-looked')
		) {
			return;
		}

		this.show(row);

	}

	static show(row) {

		const template = row.querySelector('.proof-candidates-preview');

		if(template === null) {
			return;
		}

		row.closest('form').querySelectorAll('.proof-candidates-looked').forEach(node => node.classList.remove('proof-candidates-looked'));
		row.classList.add('proof-candidates-looked');

		row.closest('.util-layout-aside').querySelector('[data-proof-side]').replaceChildren(template.content.cloneNode(true));

	}

	static forget(form) {

		if(form.querySelector('.proof-candidates-looked') !== null) {
			return;
		}

		const row = Array.from(form.querySelectorAll('.proof-candidates-proof')).find(node => node.querySelector('.proof-candidates-preview') !== null);

		if(row === undefined) {
			form.closest('.util-layout-aside').querySelector('[data-proof-side]').replaceChildren();
		} else {
			this.show(row);
		}

	}

}

class ProofMissing {

	static changeReason(group) {

		const reason = group.qs('input:checked');
		const form = group.firstParent('form');

		// Le choix répond à « Choisissez un motif. » : les erreurs tombent avec lui, comme au prochain envoi, qui relèvera ce qui reste faux.
		// hideErrors() ne voit que les descendants, et la marque du formulaire garde le bouton d'envoi en rouge.
		Lime.Alert.hideErrors(form);
		form.classList.remove('form-error');

		// proofReason et proofReasonText sur une opération bancaire ou une ligne de caisse, reason et reasonText sur un groupe d'écritures
		const wrapper = form.qs('[data-wrapper="'+ reason.name +'Text"]');

		if(reason.value === group.dataset.reasonOther) {
			wrapper.removeHide();
		} else {
			wrapper.hide();
		}

	}

}

class ProofVat {

	static refresh(container) {

		const lines = container.qsa('.proof-vat-line');

		lines.forEach(line => line.qs('.proof-vat-remove').classList.toggle('hide', lines.length === 1));

		const amount = this.getAmount(container);

		if(lines.length === 1) {

			const rate = parseFloat(lines[0].qs('.proof-vat-rate').value);
			const vat = lines[0].qs('.proof-vat-amount');

			if((vat.value === '' || vat.dataset.proposed === '1') && isNaN(amount) === false && isNaN(rate) === false) {
				vat.value = calculateVatFromIncluding(amount, rate).toFixed(2);
				vat.dataset.proposed = '1';
			}

		} else {

			// Une TVA proposée l'a été sur tout le TTC à un seul taux : à plusieurs taux, la base de chacun
			// n'est connue que de celui qui saisit (G4-4)
			container.qsa('.proof-vat-amount[data-proposed="1"]').forEach(vat => {
				vat.value = '';
				delete vat.dataset.proposed;
			});

		}

		const currency = this.getCurrency(container);

		container.qsa('.proof-vat-currency').forEach(node => node.innerHTML = currency);

		const ht = container.firstParent('form').qs('.proof-complete-ht');

		if(ht === null) {
			return;
		}

		const vats = Array.from(container.qsa('.proof-vat-amount')).map(node => parseFloat(node.value));

		// À plusieurs taux, le HT ne se déduit qu'une fois chaque TVA saisie
		if(isNaN(amount) || (vats.length > 1 && vats.some(vat => isNaN(vat)))) {
			ht.innerHTML = '';
			return;
		}

		ht.innerHTML = formatNumber(amount - vats.reduce((total, vat) => total + (isNaN(vat) ? 0 : vat), 0)) +'\u00a0'+ currency;

	}

	static getAmount(container) {

		const input = container.firstParent('form').qs('[name="amount"]');

		return parseFloat(input === null ? container.dataset.amount : input.value);

	}

	static getCurrency(container) {

		const select = container.firstParent('form').qs('[name="currency"]');

		return (select === null) ? container.dataset.currency : select.value;

	}

	static addLine(container) {

		const lines = container.qs('.proof-vat-lines');
		const index = Math.max(-1, ...Array.from(lines.qsa('.proof-vat-rate')).map(node => parseInt(node.name.match(/\[(\d+)\]/)[1]))) + 1;

		lines.insertAdjacentHTML('beforeend', container.qs('template').innerHTML.replaceAll('__index__', index));

		this.refresh(container);

		lines.lastElementChild.qs('.proof-vat-rate').focus();

	}

	/**
	 * La ligne part après le clic : retirée pendant, elle laisse la cible hors du document, et le champ
	 * rapide qui la porte, ne la retrouvant plus chez lui (`Lime.Dropdown.startCloseListener()`), se ferme.
	 */
	static removeLine(button) {

		const container = button.firstParent('.proof-vat');
		const line = button.firstParent('.proof-vat-line');

		setTimeout(() => {
			line.remove();
			this.refresh(container);
		}, 0);

	}

}

/**
 * Dans « Corriger le justificatif », le SIREN et le tiers se remplissent l'un l'autre au choix d'une ligne
 * de leur liste, jamais pendant la frappe.
 */
class ProofComplete {

	// Une ligne de tiers proposée par le SIREN (`proof:querySiren`) pose ce tiers. « Sélectionner « … » »
	// garde le texte tapé et ne désigne personne.
	static selectSiren(input, detail) {

		const field = input.firstParent('form').qs('[data-proof-complete="thirdParty"]');

		// Rattaché, un justificatif qui a déjà son tiers n'a plus de champ Tiers à remplir
		if(field === null || detail.thirdParty === undefined) {
			return;
		}

		AutocompleteField.apply(field, detail.thirdParty);

		// La ligne choisie est le SIREN de ce tiers, que sa partie `thirdParty` ne porte pas
		field.dataset.siren = detail.itemText;

	}

	// Le SIREN d'un autre tiers, déjà saisi, n'est pas remplacé : rien ne dit lequel des deux est le bon. L'écran
	// le dit (`refreshSiren()`)
	static selectThirdParty(input, detail) {

		input.dataset.siren = detail.siren ?? '';

		const field = input.firstParent('form').qs('[data-proof-complete="siren"]');

		if(field === null || detail.siren === undefined || detail.siren === null) {
			return;
		}

		const siren = field.value.replace(/\s+/g, '');

		if(siren === '' || siren === detail.siren) {
			AutocompleteField.apply(field, {
				value: detail.siren,
				itemText: detail.siren
			});
		}

	}

	static refreshSiren(form) {

		const info = form.qs('.proof-complete-siren-other');

		if(info === null) {
			return;
		}

		const sirenThirdParty = form.qs('[data-proof-complete="thirdParty"]')?.dataset.siren ?? '';
		const siren = form.qs('[data-proof-complete="siren"]').value.replace(/\s+/g, '');

		info.qs('.proof-complete-siren-other-value').textContent = sirenThirdParty;
		info.classList.toggle('hide', sirenThirdParty === '' || siren === '' || siren === sirenThirdParty);

	}

}

document.delegateEventListener('autocompleteSelect', '#panel-proof-complete [data-proof-complete="siren"]', function(e) {
	ProofComplete.selectSiren(this, e.detail);
	ProofComplete.refreshSiren(this.firstParent('form'));
});

document.delegateEventListener('input', '#panel-proof-complete [data-proof-complete="siren"]', function() {
	ProofComplete.refreshSiren(this.firstParent('form'));
});

document.delegateEventListener('autocompleteSelect', '#panel-proof-complete [data-proof-complete="thirdParty"]', function(e) {
	ProofComplete.selectThirdParty(this, e.detail);
	ProofComplete.refreshSiren(this.firstParent('form'));
});

document.addEventListener('paste', event => ProofDeposit.paste(event));
// Sur `window`, avant les liens que le cadriciel écoute en capture sur `document`, qui suivraient l'adresse de la flèche.
window.addEventListener('click', event => ProofRead.back(event), true);
window.addEventListener('click', event => ProofAttach.tap(event), true);
window.addEventListener('click', event => ProofAttach.follow(event), true);
document.delegateEventListener('click', '.proof-vat-add', function() {
	ProofVat.addLine(this.firstParent('.proof-vat'));
});

document.delegateEventListener('click', '.proof-vat-remove', function() {
	ProofVat.removeLine(this);
});

document.delegateEventListener('input', '.proof-vat-amount', function() {
	delete this.dataset.proposed;
	ProofVat.refresh(this.firstParent('.proof-vat'));
});

document.delegateEventListener('input', '.proof-vat-rate', function() {
	ProofVat.refresh(this.firstParent('.proof-vat'));
});

document.delegateEventListener('input', 'form [name="amount"]', function() {

	const container = this.firstParent('form').qs('.proof-vat');

	if(container !== null) {
		ProofVat.refresh(container);
	}

});

document.delegateEventListener('change', 'form [name="currency"]', function() {

	const container = this.firstParent('form').qs('.proof-vat');

	if(container !== null) {
		ProofVat.refresh(container);
	}

});

// Un panneau de masse se rouvre vérifié à chaque choix, tiers compris, choisi dans sa liste (`BatchUi`)
document.delegateEventListener('change', '[data-proof-batch] [data-batch-refresh]', function() {
	this.firstParent('form').requestSubmit();
});

document.delegateEventListener('autocompleteSelect', '[data-proof-batch]', function() {
	this.requestSubmit();
});
