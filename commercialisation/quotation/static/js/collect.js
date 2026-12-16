class QuotationCollect {

	static previewing = false;
	static previewAgain = false;
	static zonesPreviewRequest = 0;

	/**
	 * Le nombre de zones côte à côte a un plafond, et un seul circuit reste possible dès qu'il y en a
	 * deux : le tableau n'a pas la place de croiser les deux. Une case fermée faute de prix le reste
	 * quoi qu'on coche.
	 */
	static limitZones(input) {

		const form = input.firstParent('form');
		const checked = form.qsa('input[name="areas[]"]:checked').length;
		const full = (checked >= parseInt(input.dataset.zonesMax));

		// `input` : le groupe de cases porte lui aussi ce nom.
		form.qsa('input[name="areas[]"]:not(:checked):not([data-closed])', other => {
			other.disabled = full;
			this.setZoneReason(other, full ? input.dataset.reasonFull : null);
		});

		const both = form.qs('[name="type"][value="both"]');

		if(both !== null) {

			both.disabled = (checked >= 2);
			this.setZoneReason(both, (checked >= 2) ? input.dataset.reasonBoth : null);

			if(both.disabled && both.checked) {
				form.qs('[name="type"]').checked = true;
			}

		}

		// Avant le rafraichissement : une case restée ouverte à une zone ferait refuser l'aperçu.
		const range = form.qs('[name="range"]');

		range.disabled = (checked < 2);
		range.firstParent('[data-wrapper="range"]').classList.toggle('hide', checked < 2);

		form.qs('[type="submit"]').disabled = (checked === 0);

		this.refreshZonesPreview(form);

	}

	static refreshZonesPreview(form) {

		const preview = form.qs('.quotation-collect-preview');
		const data = new FormData(form);
		const hasZone = data.has('areas[]');

		const previewError = form.qs('.quotation-collect-preview-error');

		preview.classList.toggle('hide', hasZone === false);
		form.qs('.quotation-collect-preview-empty').classList.toggle('hide', hasZone);
		previewError.classList.add('hide');

		// Les réponses n'arrivent pas forcément dans l'ordre des réglages : seule la dernière demande s'affiche.
		const request = ++this.zonesPreviewRequest;

		if(hasZone === false) {
			return;
		}

		// Sans contexte : son verrou refuserait un réglage tant que le précédent n'a pas répondu.
		new Ajax.Query()
			.trigger(preview)
			.method('GET')
			.url(preview.dataset.url + '&' + new URLSearchParams(data))
			.fetch()
			.then(json => {

				if(request === this.zonesPreviewRequest) {
					preview.qs('iframe').srcdoc = json.html;
				}

			}, () => {

				// Le document en place montre le réglage d'avant : il ne reste pas affiché pour le nouveau.
				if(request === this.zonesPreviewRequest) {
					preview.classList.add('hide');
					previewError.classList.remove('hide');
				}

			});

	}

	static watchZonesPreview(preview) {

		const header = preview.firstParent('.panel').qs('.panel-header');

		preview.firstParent('form').style.setProperty('--util-composer-top', header.offsetHeight + 'px');

		new ResizeObserver(() => this.scaleZonesPreview(preview)).observe(preview);

		this.refreshZonesPreview(preview.firstParent('form'));

	}

	static loadZonesPreview(iframe) {

		const preview = iframe.parentElement;
		const scrollbar = iframe.offsetWidth - iframe.contentDocument.documentElement.clientWidth;

		preview.style.setProperty('--quotation-collect-preview-scrollbar', scrollbar + 'px');

		this.scaleZonesPreview(preview);

	}

	static scaleZonesPreview(preview) {
		// Masqué, le cadre n'a aucune largeur à laquelle se réduire.
		const width = preview.qs('iframe').offsetWidth;

		if(width > 0) {
			preview.style.setProperty('--quotation-collect-preview-scale', preview.clientWidth / width);
		}
	}

	static setZoneReason(input, reason) {

		const content = input.nextElementSibling;
		const reasonExisting = content.qs('.quotation-collect-download-reason');

		if(reasonExisting !== null) {
			reasonExisting.remove();
		}

		if(reason !== null) {

			const node = document.createElement('span');
			node.classList.add('quotation-collect-download-reason');
			node.textContent = reason;

			content.append(node);

		}

	}

	static toggleScope(radio) {

		const form = radio.firstParent('form');
		const fields = form.qs('#quotation-collect-scope');

		if(fields === null) {
			return;
		}

		fields.classList.toggle('hide', radio.value !== 'restricted');

	}

	/**
	 * L'aperçu des réglages d'une collecte suit la saisie : chaque réglage changé le redemande au
	 * serveur, qui calcule seul ce qui bouge. La case des facteurs vide ses deux champs à son
	 * `click`, avant ce `change` : ce sont eux qui disent au serveur que le filtre est éteint.
	 */
	static refreshPreview(form) {

		const preview = form.qs('#quotation-collect-preview');

		if(preview === null) {
			return;
		}

		const parameters = new URLSearchParams();

		for(const name of ['id', 'collect', 'minimum', 'trimLow', 'trimHigh', 'ratioHigh', 'ratioLow']) {

			const field = form.qs('[name="' + name + '"]');

			if(field === null) {
				return;
			}

			parameters.set(name, field.value);

		}

		const outside = form.qs('[name="outside"]:checked');

		if(outside !== null) {
			parameters.set('outside', outside.value);
		}

		// Un aperçu demandé pendant qu'un autre calcule attend sa réponse puis part avec les réglages
		// du moment : seul le dernier compte, et le verrou refuserait le second.
		if(QuotationCollect.previewing) {
			QuotationCollect.previewAgain = true;
			return;
		}

		QuotationCollect.previewing = true;

		// Une requête GET ne porte pas de corps : les réglages passent par l'URL. Le contexte est le
		// corps du panneau, qui porte les champs, où un réglage refusé place son message, mais pas le
		// pied : le verrou du formulaire entier désactiverait le bouton « Reconstruire » au moment
		// même où son clic fait partir le `change` du champ quitté.
		new Ajax.Query(form.qs('.panel-body'))
			.method('GET')
			.url('/quotation/community:previewRebuildCollect?' + parameters.toString())
			.fetch()
			.finally(() => {

				QuotationCollect.previewing = false;

				if(QuotationCollect.previewAgain) {
					QuotationCollect.previewAgain = false;
					QuotationCollect.refreshPreview(form);
				}

			});

	}

}

document.delegateEventListener('change', '#quotation-collect-create [name="scope"]', e => {

	QuotationCollect.toggleScope(e.delegateTarget);

});

document.delegateEventListener('change', '#quotation-collect-rebuild [name]', e => {

	QuotationCollect.refreshPreview(e.delegateTarget.firstParent('form'));

});

/**
 * Le téléchargement du relevé d'une collecte, dans son panneau : le fichier reçu ferme le panneau,
 * un refus répond par ses instructions, qu'`Ajax.Query.fetch()` résout en JSON et non en `Blob`.
 */
class QuotationCollectDownload extends Ajax.Query {

	fetch() {

		return super.fetch().then(result => {

			if(result instanceof Blob) {
				Lime.Panel.close(this.context.firstParent('.panel'));
			}

			return result;

		});

	}

}
