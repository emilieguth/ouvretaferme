/**
 * Le dépôt d'une demande d'aide comptable (`AccountingHelpUi::create()`) : le composant d'accueil
 * (`main/onboarding.js`) porte les deux étapes, ce fichier ce qui est propre à la demande.
 *
 * Un seul formulaire porte les deux étapes et ne part qu'une fois, à « Envoyer ma demande ». Avant
 * cela, « Continuer » fait vérifier les exercices par le serveur, avec leurs FEC : une ligne sans
 * date, sans FEC ou dont le fichier n'est pas un FEC se signale sur son champ dès l'étape 1, et non
 * après l'envoi de tout le reste.
 */
class CompanyAccountingHelp extends MainOnboarding {

	static init() {

		// Les lignes du serveur portent les index 0 à n - 1 : addRow() numérote les suivantes à partir
		// de là, sans quoi deux lignes partageraient le même nom de champ.
		this.index = this.root.querySelectorAll('.onboarding-rows > .onboarding-row').length - 1;

		this.root.qsa('select[name="software"]', select => this.changeSoftware(select));

	}

	static next() {

		if(this.step > 1) {
			super.next();
			return;
		}

		// Seuls les FEC partent à la vérification, qui lit leur en-tête : un fichier qui n'en est pas
		// un se signale sur sa ligne dès l'étape 1. Les pièces de l'étape 2 n'y ont rien à faire, et le
		// serveur relira tout à l'envoi.
		if(this.checkUpload() === false) {
			return;
		}

		const body = this.form.form();

		this.form.qsa('input[type="file"]', input => {

			if(input.name.startsWith('fec[') && input.disabled === false && input.files.length > 0) {
				body.set('fecName'+ input.name.substring(3), input.files[0].name);
			} else {
				body.delete(input.name);
			}

		});

		new Ajax.Query(this.form)
			.method('post')
			.url(this.form.dataset.check)
			.body(body)
			.fetch();

	}

	static advance() {
		super.next();
	}

	/**
	 * Un envoi refusé marque le formulaire lui-même (`form-error`), et le halo rouge passerait sur le
	 * bouton de l'autre étape : il s'efface au changement d'étape, comme dans le tunnel d'import des FEC.
	 */
	static onStep(step) {
		this.form.classList.remove('form-error');
	}

	static add() {

		this.addRow(this.root.qs('[data-accounting-help-template]'), this.root.qs('.onboarding-rows'));
		this.renderPreview();

	}

	static removeRow(row) {

		super.removeRow(row);
		this.renderPreview();

	}

	static changeSoftware(select) {

		const field = select.closest('.onboarding-field');

		field.qs('[data-accounting-help-software-other]').classList.toggle('hide', select.value !== 'other');
		field.qsa('[data-accounting-help-software-doc]', node => node.classList.toggle('hide', node.dataset.accountingHelpSoftwareDoc !== select.value));

	}

	/**
	 * La tenue ne se choisit qu'en micro, comme à la création d'un exercice : au réel, elle est imposée
	 * et se lit en texte. Tant que le régime n'est pas choisi, le champ entier reste masqué.
	 */
	static changeTaxSystem(select) {

		const row = select.closest('.onboarding-row');
		const accountingMode = row.qs('select[name^="accountingMode["]');
		const isMicro = ['micro-ba', 'micro-entreprise'].includes(select.value);

		accountingMode.closest('.onboarding-field').classList.toggle('hide', select.value === '');
		accountingMode.classList.toggle('hide', isMicro === false);
		row.qs('[data-accounting-help-mode-forced]').classList.toggle('hide', isMicro);

		this.changeAccountingMode(accountingMode);

	}

	/**
	 * Le type ne se choisit qu'au plan comptable, tenue choisie ou imposée, et le réel normal impose
	 * l'engagement : il se lit alors en texte, comme la tenue imposée.
	 */
	static changeAccountingMode(accountingMode) {

		const row = accountingMode.closest('.onboarding-row');
		const taxSystem = row.qs('select[name^="taxSystem["]');
		const accountingType = row.qs('select[name^="accountingType["]');
		const isAccounting = taxSystem.value !== '' && (accountingMode.classList.contains('hide') || accountingMode.value === 'accounting');
		const isReelNormal = ['ba-reel-normal', 'reel-normal-general'].includes(taxSystem.value);

		accountingType.closest('.onboarding-field').classList.toggle('hide', isAccounting === false);
		accountingType.classList.toggle('hide', isReelNormal);
		row.qs('[data-accounting-help-type-forced]').classList.toggle('hide', isReelNormal === false);

		this.renderPreview();

	}

	/**
	 * Le nombre et le poids des fichiers se contrôlent avant l'envoi : au-delà, le serveur web refuse
	 * le corps entier sans que l'application le voie, et la réponse n'est plus une réponse ajax.
	 */
	static checkUpload() {

		const texts = this.texts;
		const files = Array.from(this.form.querySelectorAll('input[type="file"]:not(:disabled)')).flatMap(input => Array.from(input.files));
		const size = files.reduce((total, file) => total + file.size, 0);

		if(files.length > texts.maxFiles) {
			Lime.Alert.showStaticError(texts.tooMany);
			return false;
		}

		if(size > texts.maxTotalSize) {
			Lime.Alert.showStaticError(texts.tooBig);
			return false;
		}

		return true;

	}

	/**
	 * Une archive .zip déposée sur une ligne peut porter les FEC d'autres exercices : chaque autre ligne
	 * gagne alors la case « Dans l'archive d'un autre exercice », qui remplace son champ de fichier par
	 * la liste des archives. Sans archive dans la demande, la case ne paraît pas.
	 *
	 * Les champs écartés sont désactivés et non seulement masqués : un champ désactivé ne part pas,
	 * donc le serveur reçoit soit le fichier, soit le renvoi `fecArchive[<i>]`, jamais les deux.
	 */
	static syncArchives() {

		const texts = this.texts;
		const rows = Array.from(this.root.querySelectorAll('.onboarding-rows > .onboarding-row'));

		const archives = rows
			.map(row => {

				const fec = row.qs('input[name^="fec["]');
				const file = (fec.disabled === false && fec.files.length > 0) ? fec.files[0] : null;

				if(file === null || file.name.toLowerCase().endsWith('.zip') === false) {
					return null;
				}

				const endDate = row.qs('input[name^="endDate["]').value;

				return {
					index: row.dataset.index,
					name: file.name,
					label: (endDate === '') ? file.name : texts.archive.replace('__year__', endDate.substring(0, 4)).replace('__name__', file.name)
				};

			})
			.filter(archive => archive !== null);

		rows.forEach(row => {

			const candidates = archives.filter(archive => archive.index !== row.dataset.index);
			const box = row.qs('[data-accounting-help-archive]');
			const fec = row.qs('input[name^="fec["]');
			const select = row.qs('select[name^="fecArchive["]');

			if(candidates.length === 0) {
				box.checked = false;
			}

			box.closest('.field-checkbox').classList.toggle('hide', candidates.length === 0);

			const selected = select.value;

			select.innerHTML = candidates.map(archive => '<option value="'+ archive.index +'" data-name="'+ archive.name.encode() +'">'+ archive.label.encode() +'</option>').join('');

			if(candidates.some(archive => archive.index === selected)) {
				select.value = selected;
			}

			fec.disabled = box.checked;
			fec.classList.toggle('hide', box.checked);
			select.disabled = (box.checked === false);
			select.classList.toggle('hide', box.checked === false);

		});

	}

	static renderPreview() {

		const body = this.root.qs('[data-accounting-help-preview]');

		if(body === null) {
			return;
		}

		this.syncArchives();

		const texts = this.texts;

		body.qsa('[data-accounting-help-card]', node => node.remove());

		const rows = Array.from(this.root.querySelectorAll('.onboarding-rows > .onboarding-row'));
		let years = 0;

		rows.forEach(row => {

			const endDate = row.qs('input[name^="endDate["]').value;
			const taxSystem = row.qs('select[name^="taxSystem["]');
			const accountingMode = row.qs('select[name^="accountingMode["]');
			const accountingType = row.qs('select[name^="accountingType["]');
			const gaecFormat = row.qs('select[name^="gaecFormat["]');
			const fec = row.qs('input[name^="fec["]');
			const archive = row.qs('select[name^="fecArchive["]');
			const statements = Array.from(row.qs('input[name^="financialStatements["]').files);

			// Une ligne sans saisie n'a pas encore de carte : l'aperçu naît vide. Le régime, la tenue et le
			// format repris de l'exercice ouvert sont déjà dits par « Votre structure », ils ne comptent
			// qu'une fois changés.
			if(
				endDate === '' &&
				this.isChosen(taxSystem) === false &&
				this.isChosen(accountingMode) === false &&
				this.isChosen(accountingType) === false &&
				this.isChosen(gaecFormat) === false &&
				archive.disabled &&
				fec.files.length === 0 &&
				statements.length === 0
			) {
				return;
			}

			years++;

			const details = [];

			if(taxSystem.value !== '') {
				details.push(taxSystem.selectedOptions[0].textContent);
				details.push(texts.modes[accountingMode.classList.contains('hide') ? 'accounting' : accountingMode.value]);
			}

			if(accountingType.closest('.onboarding-field').classList.contains('hide') === false) {

				const type = accountingType.classList.contains('hide') ? 'accrual' : accountingType.value;

				if(type !== '') {
					details.push(texts.types[type]);
				}

			}

			if(gaecFormat !== null && gaecFormat.value !== '') {
				details.push(gaecFormat.selectedOptions[0].textContent);
			}

			const title = (endDate === '') ? texts.yearEmpty : texts.year.replace('__value__', endDate.substring(0, 4));
			let file = texts.fecMissing;

			if(archive.disabled === false) {
				file = texts.fecIn.replace('__value__', archive.selectedOptions[0].dataset.name);
			} else if(fec.files.length > 0) {
				file = fec.files[0].name;
			}

			this.addCard(body, title, (details.length > 0 ? details.join(', ').encode() +'<br>' : '') + [file, ...statements.map(statement => statement.name)].map(name => name.encode()).join('<br>'));

		});

		let documents = 0;

		this.form.qsa('input[data-accounting-help-files]', input => {

			if(input.files.length === 0) {
				return;
			}

			documents += input.files.length;

			this.addCard(body, texts.files[input.dataset.accountingHelpFiles], Array.from(input.files).map(file => file.name.encode()).join('<br>'));

		});

		const summary = [];

		if(years > 0) {
			summary.push((years === 1 ? texts.yearsOne : texts.yearsMany).replace('__value__', years));
		}

		if(documents > 0) {
			summary.push((documents === 1 ? texts.documentsOne : texts.documentsMany).replace('__value__', documents));
		}

		this.root.qs('[data-accounting-help-header]').classList.toggle('hide', summary.length === 0);
		this.root.qs('[data-accounting-help-summary]').innerHTML = summary.join(', ');

	}

	/**
	 * `option[selected]` lit l'attribut rendu par le serveur, que le choix de l'utilisateur ne déplace pas.
	 */
	static isChosen(select) {
		return select !== null && select.value !== '' && select.value !== (select.qs('option[selected]')?.value ?? '');
	}

	static addCard(body, title, content) {
		body.insertAdjacentHTML('beforeend', '<div class="util-card" data-accounting-help-card><div class="util-card-title">'+ title.encode() +'</div><p class="util-annotation mb-0">'+ content +'</p></div>');
	}

}

document.delegateEventListener('click', '#accounting-help [data-accounting-help-add]', function(e) {
	MainOnboarding.of(this)?.add();
});

document.delegateEventListener('change', '#accounting-help select[name="software"]', function(e) {
	MainOnboarding.of(this)?.changeSoftware(this);
});

document.delegateEventListener('change', '#accounting-help select[name^="taxSystem["]', function(e) {
	MainOnboarding.of(this)?.changeTaxSystem(this);
});

document.delegateEventListener('change', '#accounting-help select[name^="accountingMode["]', function(e) {
	MainOnboarding.of(this)?.changeAccountingMode(this);
});

document.delegateEventListener('change', '#accounting-help select', function(e) {
	MainOnboarding.of(this)?.renderPreview();
});

// Le clic précède la soumission, et la soumission implicite par Entrée passe aussi par un clic sur
// ce bouton : l'arrêter ici empêche form.js d'envoyer, ce qu'un écouteur de `submit` posé après lui
// ne pourrait plus faire.
document.delegateEventListener('click', '#accounting-help [data-accounting-help-submit]', function(e) {

	if(MainOnboarding.of(this)?.checkUpload() === false) {
		e.preventDefault();
		e.stopImmediatePropagation();
	}

});
