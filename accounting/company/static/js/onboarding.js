class CompanyOnboarding extends MainOnboarding {

	static start(root) {

		MainOnboarding.current = this;

		this.root = root;
		this.index = 0;

		// L'état de classe survit aux navigations ajax : sans cet oubli, un SIRET interrogé puis
		// retapé à l'identique après un rechargement ne relancerait rien ni n'afficherait rien
		// (point 265 du relecteur).
		this.queriedSiret = null;

		// Posé sur root, recréé à chaque rendu : un délégué sur document s'accumulerait en
		// navigation ajax.
		root.qs('[data-onboarding-block="known"]')?.addEventListener('input', () => this.renderPreviewStructure());

		this.init();
		this.goTo(parseInt(root.dataset.step) || 1, this.isRedrawn());
		this.historyEntry = Lime.History.currentTimestamp;
		this.watchErrors();

	}

	static onStep(step) {

		Array.from(this.root.querySelectorAll('.onboarding-progress-names > span')).forEach((node, index) => {
			node.innerHTML = (index + 1 === step) ? '<b>'+ node.textContent +'</b>' : node.textContent;
		});

	}

	static next() {

		const form = this.currentForm();

		if(form) {
			form.requestSubmit();
		} else {
			super.next();
		}

	}

	static currentForm() {

		const forms = Array.from(this.root.querySelectorAll('.onboarding-step.is-current form'));

		return forms.find(form =>
			form.offsetParent !== null &&
			Array.from(form.querySelectorAll('button[type="submit"]')).some(button => button.offsetParent !== null)
		) ?? null;

	}

	static watchErrors() {

		new MutationObserver(mutations => {

			for(const mutation of mutations) {

				if(mutation.target.classList.contains('form-error-wrapper')) {

					const section = mutation.target.closest('.onboarding-step');

					if(section && parseInt(section.dataset.step) < this.step) {
						this.goTo(parseInt(section.dataset.step));
					}

				}

			}

		}).observe(this.root, {attributes: true, attributeFilter: ['class'], subtree: true});

	}

	static changeMode(radio) {

		const section = radio.closest('.onboarding-step');
		const isCashReceipts = (radio.value === 'cash-receipts');

		this.toggleBlock(section.qs('[data-onboarding-cash-receipts]'), isCashReceipts);
		this.toggleBlock(section.qs('[data-onboarding-accounting]'), isCashReceipts === false);

		this.root.qs('[data-onboarding-tip-mode="cash-receipts"]')?.classList.toggle('hide', isCashReceipts === false);
		this.root.qs('[data-onboarding-tip-mode="accounting"]')?.classList.toggle('hide', isCashReceipts);

		section.qs('[data-onboarding-footer]').classList.remove('hide');
		section.qs('[data-onboarding-submit-cash-receipts]')?.classList.toggle('hide', isCashReceipts === false);
		section.qs('[data-onboarding-submit-accounting]')?.classList.toggle('hide', isCashReceipts);

		if(isCashReceipts === false) {

			const taxSystem = section.qs('input[name="taxSystem"]:checked');

			if(taxSystem) {
				this.changeTaxSystem(taxSystem);
			} else {
				section.qs('select[name="accountingType"]').disabled = true;
			}

		}

		this.renderPreview();

	}

	static changeTaxSystem(radio) {

		const section = radio.closest('.onboarding-step');
		const isMicro = ['micro-ba', 'micro-entreprise'].includes(radio.value);
		const isReelNormal = ['ba-reel-normal', 'reel-normal-general'].includes(radio.value);

		// Seul le réel normal impose l'engagement ; partout ailleurs la trésorerie est proposée et
		// reste modifiable, y compris au réel simplifié (comptabilité super-simplifiée, CGI art. 74).
		const type = section.qs('select[name="accountingType"]');
		type.disabled = isReelNormal;
		type.value = isReelNormal ? 'accrual' : 'cash';

		section.qs('[data-onboarding-type-deduced]').classList.toggle('hide', isReelNormal);
		section.qs('[data-onboarding-type-forced]').classList.toggle('hide', isReelNormal === false);
		section.qs('[data-onboarding-forced-mode]').classList.toggle('hide', isMicro);

		const cashReceiptsTile = section.qs('input[name="accountingMode"][value="cash-receipts"]').closest('.field-radio-group-item');
		cashReceiptsTile.classList.toggle('hide', isMicro === false);

		this.renderPreview();

	}

	static toggleBlock(block, show) {

		if(block === null) {
			return;
		}

		block.classList.toggle('hide', show === false);
		block.qsa('input, select', field => field.disabled = (show === false || field.hasAttribute('data-onboarding-frozen')));

	}

	static formatSiret(siret) {

		return siret.slice(0, 9).replace(/(\d{3})(?=\d)/g, '$1 ') + ' ' + siret.slice(9);

	}

	// Le récapitulatif suit la saisie de l'étape 1 sans attendre la validation : sinon il montre
	// encore le nom du compte pendant que le formulaire porte la raison sociale de l'annuaire,
	// deux valeurs sous un même libellé (R21). Même principe que renderPreview() pour l'exercice,
	// qui suit les tuiles cochées. Les lignes existent toutes dans le DOM à cette étape, masquées
	// tant qu'elles sont vides.
	static renderPreviewStructure() {

		const known = this.root.qs('[data-onboarding-block="known"]');

		if(known === null) {
			return;
		}

		const setLine = (property, value) => {

			const line = this.root.qs('[data-onboarding-preview="'+ property +'"]');

			if(line === null) {
				return;
			}

			line.classList.toggle('hide', value === '');
			line.qs('[data-onboarding-preview-value]').textContent = value;

		};

		const getValue = (name) => (known.qs('[name="'+ name +'"]')?.value ?? '').trim();

		const category = known.qs('select[name="legalCategory"]');
		const vat = known.qs('select[name="hasVat"]');

		setLine('legalName', getValue('legalName'));
		setLine('siret', getValue('siret'));
		setLine('legalCity', getValue('legalCity'));
		setLine('legalCategory', category?.value ? category.options[category.selectedIndex].textContent : '');

		// La ligne TVA n'existe qu'à partir de l'étape 2 ; setLine sort de lui-même quand elle
		// n'est pas là, et la suit dès que « Retour » rouvre l'étape 1 par-dessus.
		setLine('hasVat', vat ? vat.options[vat.selectedIndex].textContent : '');

	}

	// La frappe ne dit rien tant que le numéro est incomplet : l'erreur n'a de sens qu'après une
	// tentative. Le même numéro n'est interrogé qu'une fois, un chiffre effacé puis retapé ne
	// relançant pas l'annuaire.
	static changeSiret(element) {

		const siret = element.value.replace(/\s/g, '');

		if(siret.match(/^[0-9]{14}$/) === null || siret === this.queriedSiret) {
			return;
		}

		this.queriedSiret = siret;

		this.querySiret(element);

	}

	static querySiret(element) {

		const block = element.closest('[data-onboarding-block]');
		const input = block.qs('input[name="siretQuery"]');
		const error = block.qs('[data-onboarding-siret-error]');
		const siret = input.value.replace(/\s/g, '');

		error.classList.add('hide');

		if(siret.match(/^[0-9]{14}$/) === null) {
			error.classList.remove('hide');
			return;
		}

		new Ajax.Query(block)
			.url('/main/place:siret?siret='+ siret)
			.method('get')
			.fetch()
			.then(json => {

				if(json.result === null) {
					error.classList.remove('hide');
					return;
				}

				this.fillKnown(json.result);

			});

	}

	static fillKnown(result) {

		const known = this.root.qs('[data-onboarding-block="known"]');

		const setValue = (name, value) => {

			const field = known.qs('[name="'+ name +'"]');

			if(field && value !== null && value !== undefined) {
				field.value = value;
			}

		};

		setValue('legalName', result.legalName);
		setValue('legalCity', result.legalCity);
		setValue('siret', result.siret ? this.formatSiret(result.siret) : result.siret);
		setValue('legalCategory', result.legalCategory);
		setValue('legalStreet1', result.legalStreet1);
		setValue('legalPostcode', result.legalPostcode);

		known.qs('[data-onboarding-address]').classList.toggle('hide', result.legalStreet1 !== null && result.legalStreet1 !== '');
		known.qs('[data-onboarding-postcode]').classList.toggle('hide', result.legalPostcode !== null && result.legalPostcode !== '');

		if(result.legalCategory !== null) {
			known.qs('[data-onboarding-deduced]')?.classList.remove('hide');
		}

		this.root.qs('[data-onboarding-block="siret"]').classList.add('hide');
		known.classList.remove('hide');

		// Le remplissage vient de l'annuaire et non de la frappe : aucun événement input ne part,
		// le récapitulatif doit être poussé à la main.
		this.renderPreviewStructure();

	}

	static refreshSiret(input) {

		const siret = input.value.replace(/\s/g, '');

		if(siret.match(/^[0-9]{14}$/) === null) {
			return;
		}

		new Ajax.Query(input.closest('form'))
			.url('/main/place:siret?siret='+ siret)
			.method('get')
			.fetch()
			.then(json => {

				if(json.result !== null) {
					this.fillKnown(json.result);
				}

			});

	}

	static renderPreview() {

		const block = this.root.qs('[data-onboarding-preview-financial-year]');

		if(block === null) {
			return;
		}

		const texts = JSON.parse(block.dataset.previewTexts);
		const section = this.root.qs('.onboarding-step[data-step="2"]');
		const mode = section.qs('input[name="accountingMode"]:checked');
		const list = block.qs('ul');

		if(mode === null) {
			list.innerHTML = '';
			block.classList.add('hide');
			return;
		}

		const line = (label, value) => '<li><span>'+ label +'</span><span>'+ value +'</span></li>';
		const tileTitle = radio => radio.closest('.field-radio-group-item').qs('.onboarding-tile-title').textContent;

		let h = line(texts.mode, tileTitle(mode));

		if(mode.value === 'cash-receipts') {

			block.qs('h4').textContent = texts.titleCashReceipts;
			h += line(texts.dates, texts.calendarYear);

		} else {

			block.qs('h4').textContent = texts.title;

			const taxSystem = section.qs('input[name="taxSystem"]:checked');

			if(taxSystem) {
				h += line(texts.taxSystem, tileTitle(taxSystem));
				h += line(texts.plan, taxSystem.value === 'micro-entreprise' ? texts.planGeneral : texts.planAgricultural);
			}

			const startDate = section.qs('input[name="startDate"]').value;
			const endDate = section.qs('input[name="endDate"]').value;

			if(startDate && endDate) {
				h += line(texts.dates, startDate.split('-').reverse().join('/') +' → '+ endDate.split('-').reverse().join('/'));
			}

			const type = section.qs('select[name="accountingType"]');
			h += line(texts.type, type.options[type.selectedIndex].textContent);

		}

		list.innerHTML = h;
		block.classList.remove('hide');

	}

}
