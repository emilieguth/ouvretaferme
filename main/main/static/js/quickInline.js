/*
 * util-quick-inline : une valeur qui devient champ sur place, dans sa cellule.
 *
 * util-quick ouvre un formulaire en plein écran (dropdown-list-minimalist), ce qui floute la page
 * et cache les cases voisines. Ici le champ prend la place de la valeur : le tableau reste sous les
 * yeux pendant la saisie.
 *
 * Le composant ne porte que l'ouverture et la fermeture. Le champ est un vrai formulaire ajax du
 * cadriciel (data-ajax-form) : Entrée l'envoie nativement, les erreurs suivent la chaîne FailWatch,
 * et la réponse remplace ce qui a changé. Échap et la perte du focus referment sans rien envoyer.
 *
 * Une boîte qui porte data-quick-inline-submit-on-blur (QuickInlineUi::get(), submitOnBlur) enregistre
 * à la perte du focus au lieu de refermer, si un champ a changé ; sinon elle referme. Échap y remet
 * aussi les champs à leur valeur d'origine : sans cela, la saisie abandonnée resterait dans la boîte
 * refermée et partirait à la prochaine sortie.
 *
 * Pendant l'envoi, la sortie ne fait rien, sur toute boîte. Le verrou d'Ajax.Query désactive le bouton
 * d'envoi : un clic sur lui retire donc le focus du champ, et la boîte se refermerait sur la réponse,
 * emportant le refus qui doit s'afficher sous le champ. Un refus rend donc le focus au champ refusé,
 * le premier de la boîte à défaut, quand rien d'autre ne l'a pris. Sur une boîte qui referme à la
 * sortie, une réponse réussie qui laisse la boîte en place sans que le focus y soit la referme, comme
 * l'aurait fait la sortie. Sur une boîte qui enregistre
 * à la sortie, une réponse qui remplace la boîte retire aussi le focus du champ après qu'Ajax.Query a
 * rendu son verrou et avant ajaxAfterFetch, et la valeur, encore différente de l'origine, repartirait.
 *
 * La valeur d'origine d'un champ est celle que la base a acceptée : elle ne change qu'à une réponse
 * réussie, si bien qu'Échap après un refus rend le texte enregistré. Une sortie qui retrouve la valeur
 * que la base vient de refuser abandonne la saisie, comme Échap, au lieu de renvoyer le même refus.
 *
 * form.reset() ne ramène pas un champ caché : pour lui, écrire value réécrit l'attribut, qui est aussi
 * sa valeur d'origine. La boîte retient donc ses champs cachés à l'ouverture et les remet à Échap, puis
 * émet quickInlineReset, pour que ce qui les montre ailleurs dans la page (les jours d'un rappel en
 * pastilles, par exemple) se remette d'accord avec eux.
 *
 * Ce qui s'ouvre avec le champ ailleurs dans la page (sous le libellé d'une ligne, par exemple) porte
 * data-quick-inline-for="<id de la boîte>" et la classe hide au repos. Il fait partie de la boîte pour
 * la sortie : le focus qui y passe ne la quitte pas, celui qui en sort vers le reste de la page la quitte.
 *
 * Une boîte locale (data-quick-inline-local, QuickInlineUi::get(), local) n'a pas de formulaire propre : son
 * champ appartient au formulaire qui la contient, et rien ne part avant lui. Entrée y est retenue, sans quoi elle
 * enverrait ce formulaire, et valide comme le bouton : la boîte se referme et lève quickInlineValidate, qui bulle
 * jusqu'à l'écran qui redessine la valeur. Dans une saisie à suggestions, Entrée choisit la suggestion surlignée et la
 * boîte reste ouverte pour un autre choix. Le test porte sur le champ et non sur une Entrée déjà retenue : la ligne
 * d'un champ semaine la retient aussi, et la saisie à suggestions ne la retient qu'après cette écoute. La sortie
 * valide de même quand un champ a changé depuis l'ouverture, et referme sinon. Échap rend à chaque champ la valeur
 * qu'il avait à l'ouverture, referme et lève quickInlineReset.
 * form.reset() n'y sert pas : il remettrait tout le formulaire parent. Une liste, une case et un bouton radio y
 * comptent comme les autres champs, une case par son état coché. Une boîte rendue ouverte, qu'aucun clic n'a
 * ouverte, n'a pas de valeur d'origine : sa première sortie referme sans valider.
 *
 * La sortie d'une boîte locale se juge au pointeur posé hors d'elle, ou au focus pris ailleurs dans la page. Un
 * focus qui ne va nulle part ne la referme pas : il y retombe quand le lien qui ouvre la boîte disparaît sous elle,
 * quand le calendrier d'un champ semaine (FormUi::week()) se referme sur la semaine choisie, et quand le calendrier
 * à plat d'un champ de plusieurs semaines (FormUi::weeks()) est repeint sous la semaine cliquée. Validée au clavier
 * ou au bouton, ou abandonnée, la boîte rend le focus au lien qui l'ouvre, qu'Entrée rouvre.
 *
 * Délégation sur document : la navigation est ajax, et une réponse remplace les boîtes sans prévenir.
 */
class MainQuickInline {

	static open(box) {

		document.qsa('.util-quick-inline.util-quick-inline-open', other => {
			if(other !== box) {
				this.close(other);
			}
		});

		if(box.dataset.quickInlineSubmitOnBlur !== undefined) {
			this.hiddens(box).forEach(field => field.dataset.quickInlineOrigin ??= field.value);
		}

		// La valeur d'origine d'une boîte locale est celle de l'ouverture : la dernière validée, que rien n'a envoyé
		if(box.dataset.quickInlineLocal !== undefined) {
			[...this.fields(box), ...this.hiddens(box)].forEach(field => field.dataset.quickInlineOrigin = this.state(field));
		}

		box.classList.add('util-quick-inline-open');
		this.linked(box).forEach(node => node.classList.remove('hide'));

		// Un champ désactivé ne prend pas le focus, et sans focus la boîte ne se refermerait plus à la sortie. Au doigt,
		// une saisie à suggestions d'une boîte locale attend qu'on la touche : son focus ouvrirait la liste en plein écran
		// avant qu'on ait rien demandé, par-dessus ce que la boîte montre. La boîte locale se referme au pointeur posé
		// hors d'elle, avec ou sans focus
		box.qs('.util-quick-inline-field input:not([type="hidden"], :disabled)', input => {

			if(box.dataset.quickInlineLocal !== undefined && input.matches('[data-autocomplete-url]') && AutocompleteField.isFullscreen()) {
				return;
			}

			input.focus();
			input.select();

		});

	}

	// Une liste de suggestions encore ouverte se referme avec la boîte : Échap ne la ferme pas d'elle-même. Au doigt, le
	// champ ouvert est sous body (AutocompleteField.move()) et se retrouve par la place qu'il a laissée dans la boîte
	static close(box) {

		box.qsa('input[data-autocomplete-url].autocomplete-open', input => AutocompleteField.remove(input));
		box.qsa('.autocomplete-placeholder', placeholder => {

			const input = document.getElementById(placeholder.id.replace(/-placeholder$/, ''));

			if(input !== null && input.classList.contains('autocomplete-open')) {
				AutocompleteField.remove(input);
			}

		});

		box.classList.remove('util-quick-inline-open');
		this.linked(box).forEach(node => node.classList.add('hide'));

	}

	static escape(box) {

		if(box.dataset.quickInlineLocal !== undefined) {
			[...this.fields(box), ...this.hiddens(box)].forEach(field => this.restore(field));
			this.close(box);
			this.focusOpener(box);
			box.dispatchEvent(new CustomEvent('quickInlineReset', {bubbles: true}));
			return;
		}

		if(box.dataset.quickInlineSubmitOnBlur !== undefined) {
			box.qs('.util-quick-inline-field', form => form.reset());
			// hideErrors() ne parcourt que les descendants de ce qu'on lui passe, et le refus pose aussi
			// form-error sur le formulaire lui-même, qui ferait encore luire le bouton d'envoi
			Lime.Alert.hideErrors(box);
			this.hiddens(box).forEach(field => field.value = field.dataset.quickInlineOrigin ?? field.value);
			delete box.dataset.quickInlineRefused;
		}

		this.close(box);

		if(box.dataset.quickInlineSubmitOnBlur !== undefined) {
			box.dispatchEvent(new CustomEvent('quickInlineReset', {bubbles: true}));
		}

	}

	// La sortie valide sans rendre le focus au lien : il va là où on l'a posé
	static validate(box, focus = true) {

		this.close(box);

		if(focus) {
			this.focusOpener(box);
		}

		box.dispatchEvent(new CustomEvent('quickInlineValidate', {bubbles: true}));

	}

	static localChanged(box) {
		return [...this.fields(box), ...this.hiddens(box)].some(field => field.dataset.quickInlineOrigin !== undefined && this.state(field) !== field.dataset.quickInlineOrigin);
	}

	// Une case et un bouton radio changent d'état coché, pas de valeur
	static state(field) {
		return field.matches('[type="checkbox"], [type="radio"]') ? String(field.checked) : field.value;
	}

	static restore(field) {

		if(field.dataset.quickInlineOrigin === undefined) {
			return;
		}

		if(field.matches('[type="checkbox"], [type="radio"]')) {
			field.checked = (field.dataset.quickInlineOrigin === 'true');
		} else {
			field.value = field.dataset.quickInlineOrigin;
		}

	}

	// Un lien sans href ne prend pas le focus : la boîte lui donne une place dans l'ordre de tabulation
	static focusOpener(box) {

		// Une boîte peut porter deux liens, dont un caché (le bouton d'ajout d'une valeur vide, et la valeur) : le focus va
		// à celui qui se voit
		const opener = Array.from(box.querySelectorAll('[data-quick-inline-open]')).find(opener => opener.closest('.hide') === null);

		if(opener === undefined) {
			return;
		}

		if(opener.matches('[href], [tabindex]') === false) {
			opener.tabIndex = 0;
		}

		opener.focus();

	}

	static blur(box) {

		if(box.dataset.quickInlineLocal !== undefined) {
			this.localChanged(box) ? this.validate(box, false) : this.close(box);
		} else if(box.dataset.quickInlineSending !== undefined) {
			return;
		} else if(box.dataset.quickInlineSubmitOnBlur === undefined) {
			this.close(box);
		} else if(this.changed(box) === false) {
			this.close(box);
		} else if(box.dataset.quickInlineRefused === this.values(box)) {
			this.escape(box);
		} else {
			box.qs('.util-quick-inline-field', form => form.requestSubmit());
		}

	}

	static sent(box, failed) {

		delete box.dataset.quickInlineSending;

		const isOpen = (box.isConnected && box.classList.contains('util-quick-inline-open'));

		if(isOpen && failed && (document.activeElement === null || document.activeElement === document.body)) {
			(box.querySelector('.form-error-wrapper :is(input:not([type="hidden"]), textarea)') ?? this.fields(box)[0])?.focus();
		}

		if(box.dataset.quickInlineSubmitOnBlur === undefined) {

			if(isOpen && failed === false && this.within(box, document.activeElement) === false) {
				this.close(box);
			}

			return;

		}

		if(failed) {
			box.dataset.quickInlineRefused = this.values(box);
		} else {
			delete box.dataset.quickInlineRefused;
			this.fields(box).forEach(field => field.defaultValue = field.value);
			this.hiddens(box).forEach(field => field.dataset.quickInlineOrigin = field.value);
		}

	}

	// Un champ caché compte comme les autres : ce qui le remplit ailleurs dans la page (un jour choisi
	// en pastille) n'envoie rien, c'est la sortie de la boîte qui l'emporte
	static changed(box) {
		return (
			this.fields(box).some(field => field.value !== field.defaultValue) ||
			this.hiddens(box).some(field => field.value !== field.dataset.quickInlineOrigin)
		);
	}

	static values(box) {
		return JSON.stringify([...this.fields(box), ...this.hiddens(box)].map(field => field.value));
	}

	static fields(box) {
		return Array.from(box.querySelectorAll('.util-quick-inline-field :is(input:not([type="hidden"]), textarea'+ (box.dataset.quickInlineLocal !== undefined ? ', select' : '') +')'));
	}

	static hiddens(box) {
		return Array.from(box.querySelectorAll('.util-quick-inline-field input[type="hidden"]'));
	}

	static linked(box) {
		return box.id ? Array.from(document.querySelectorAll('[data-quick-inline-for="'+ box.id +'"]')) : [];
	}

	// Lime.Dropdown déplace la liste d'un menu sous body à son ouverture : elle reste dans la boîte par le
	// bouton qui l'a ouverte, qui porte le même data-dropdown-id sans suffixe. Au doigt, une saisie à suggestions passe
	// en plein écran avec sa liste sous body (AutocompleteField.move()) : elle reste dans la boîte par la place qu'elle
	// y a laissée, #<id du champ>-placeholder
	static within(box, node) {

		if(box.contains(node) || this.linked(box).some(linked => linked.contains(node))) {
			return true;
		}

		const wrapper = (node instanceof Element) ? node.closest('.autocomplete-wrapper') : null;

		if(wrapper !== null) {
			const placeholder = document.getElementById(wrapper.id.replace(/-wrapper$/, '-placeholder'));
			return (placeholder !== null && this.within(box, placeholder));
		}

		const list = (node instanceof Element) ? node.closest('[data-dropdown-id$="-list"], [data-dropdown-id$="-backdrop"]') : null;

		if(list === null) {
			return false;
		}

		const button = document.querySelector('[data-dropdown-id="'+ list.dataset.dropdownId.replace(/-(list|backdrop)$/, '') +'"]');

		return (button !== null && this.within(box, button));

	}

	// La boîte ouverte qui tient le focus, ou ce qui s'est ouvert avec elle. Un focus qui n'est nulle part désigne la
	// boîte locale ouverte : le lien qui l'ouvre disparaît sous elle, le calendrier d'un champ semaine, refermé sur la
	// semaine choisie, remet sa liste dans le champ, où la semaine qui tenait le focus le perd, et le calendrier à plat
	// de FormUi::weeks() est repeint à chaque clic, la semaine cliquée avec lui
	static escaping() {

		const boxes = Array.from(document.querySelectorAll('.util-quick-inline.util-quick-inline-open'));
		const active = document.activeElement;

		if(active === null || active === document.body) {
			return boxes.find(box => box.dataset.quickInlineLocal !== undefined) ?? null;
		}

		return boxes.find(box => this.within(box, active)) ?? null;

	}

	// Une fenêtre qui perd le focus ne referme rien : c'est ce qui arrive quand un champ fichier ouvre le
	// sélecteur du système, et la boîte doit être encore là pour recevoir le fichier choisi
	static leave(box, e) {

		if(
			box.classList.contains('util-quick-inline-open') &&
			document.hasFocus() &&
			(box.dataset.quickInlineLocal === undefined || e.relatedTarget !== null) &&
			this.within(box, e.relatedTarget) === false
		) {
			this.blur(box);
		}

	}

}

// L'envoi commence à ajaxBeforeFetch et non à submit : form.js peut refuser l'envoi avant la requête
// (une URL invalide, le verrou d'Ajax.Query), et la boîte ne recevrait alors jamais de réponse
document.addEventListener('ajaxBeforeFetch', e => {

	const box = e.detail.trigger?.closest('.util-quick-inline') ?? null;

	if(box !== null) {
		box.dataset.quickInlineSending = '';
	}

});

// Une réponse qui remplace la boîte la détache : ajax.js émet alors sur le document, et le détail
// porte encore le nœud d'origine, dont closest() remonte la branche détachée
document.addEventListener('ajaxAfterFetch', e => {

	const box = e.detail.trigger?.closest('.util-quick-inline') ?? null;

	if(box !== null) {
		MainQuickInline.sent(box, e.detail.failed !== false);
	}

});

// Un lien qui ouvre la boîte hors d'elle (le code d'une case) la nomme ; celui qu'elle porte ouvre la sienne
document.delegateEventListener('click', '[data-quick-inline-open]', function(e) {

	e.preventDefault();

	const box = this.dataset.quickInlineOpen ? document.getElementById(this.dataset.quickInlineOpen) : this.closest('.util-quick-inline');

	if(box !== null) {
		MainQuickInline.open(box);
	}

});

// Le lien d'une boîte locale, que la boîte a mis dans l'ordre de tabulation, s'ouvre au clavier comme un lien
document.delegateEventListener('keydown', '.util-quick-inline-local [data-quick-inline-open]:not([href])', function(e) {

	if(e.key === 'Enter') {
		e.preventDefault();
		MainQuickInline.open(this.closest('.util-quick-inline'));
	}

});

// Le pointeur posé hors d'une boîte locale ouverte vaut sa sortie, que le focus ait bougé ou non
document.addEventListener('pointerdown', e => {

	document.qsa('.util-quick-inline-local.util-quick-inline-open', box => {

		if(MainQuickInline.within(box, e.target) === false) {
			MainQuickInline.blur(box);
		}

	});

});

// Échap n'abandonne que la saisie : le panneau qui contient la boîte, fermé au relâchement d'Échap
// (Lime.Panel.closeEscape()), attend l'appui suivant. Lime.Escape retient l'appui et son relâchement, et passe
// d'abord la main au menu ouvert dans la boîte
Lime.Escape.register(() => {

	const box = MainQuickInline.escaping();

	if(box === null) {
		return false;
	}

	MainQuickInline.escape(box);
	return true;

});

document.delegateEventListener('keydown', '.util-quick-inline-field', function(e) {

	const box = this.closest('.util-quick-inline');

	if(e.key === 'Enter' && box.dataset.quickInlineLocal !== undefined && e.target.matches('textarea, button, input[data-autocomplete-url]') === false) {
		e.preventDefault();
		MainQuickInline.validate(box);
	}

});

document.delegateEventListener('click', '[data-quick-inline-validate]', function(e) {

	e.preventDefault();
	MainQuickInline.validate(this.closest('.util-quick-inline'));

});

document.delegateEventListener('focusout', '.util-quick-inline', function(e) {
	MainQuickInline.leave(this, e);
});

document.delegateEventListener('focusout', '[data-quick-inline-for]', function(e) {

	const box = document.getElementById(this.dataset.quickInlineFor);

	if(box !== null) {
		MainQuickInline.leave(box, e);
	}

});

// Un clic dans ce qui s'est ouvert avec le champ ne doit pas lui retirer le focus, sinon la perte du
// focus referme tout avant que le clic n'arrive. Le libellé d'un bouton radio le lui donne malgré tout,
// à son activation : c'est within() qui garde alors la boîte ouverte
document.delegateEventListener('mousedown', '[data-quick-inline-for]', function(e) {
	e.preventDefault();
});
