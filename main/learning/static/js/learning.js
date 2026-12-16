/**
 * Le dépôt d'un fichier sur une leçon, dès qu'il est choisi.
 *
 * Le champ est vidé dès que son fichier est repris dans le corps de la requête : sans cela, choisir
 * de nouveau le même fichier ne déclencherait aucun `change`. La réponse remplace la liste des
 * fichiers, champ compris.
 */
class LearningAttachment {

	static upload(input) {

		if(input.files.length === 0) {
			return;
		}

		const file = input.files[0];

		input.value = '';

		// Au-delà de la limite de nginx, la requête s'arrête avant PHP et ne revient qu'en 413, sans
		// message : le poids se juge donc aussi ici, le serveur gardant le dernier mot.
		if(file.size > parseInt(input.dataset.sizeMax)) {
			Lime.Alert.showStaticError(input.dataset.sizeError);
			return;
		}

		const body = new FormData();
		body.append('lesson', input.dataset.lesson);
		body.append('file', file);

		// Le contexte verrouille la liste pendant l'envoi et refuserait sans rien dire un second
		// fichier choisi entre-temps : le champ ne s'ouvre plus tant que le premier n'est pas parti.
		input.disabled = true;

		new Ajax.Query(input.closest('#lesson-attachments'))
			.url(input.dataset.url)
			.body(body)
			.fetch()
			.finally(() => input.disabled = false);

	}

}

/**
 * Le panneau de partage. Les promotions : une case décochée n'envoie pas ses dates, qui restent
 * désactivées. La cocher les rouvre, et remet l'ouverture du jour dans un champ vide. La case et
 * ses deux dates sont dans le groupe de leur promotion.
 *
 * L'annonce pesée et son e-mail suivent ce qui est coché : le serveur les recalcule pour un groupe
 * (`preview()`), où les dates décident d'un nombre ou d'un jour de départ. Le panneau d'un réseau
 * n'a pas de choix : il envoie l'e-mail aux membres.
 */
class LearningShare {

	static toggle(checkbox) {

		const row = checkbox.closest('.form-group');

		row.querySelectorAll('input[type="date"]').forEach(input => input.disabled = (checkbox.checked === false));

		const opensAt = row.querySelector('input[data-default]');

		if(checkbox.checked && opensAt.value === '') {
			opensAt.value = opensAt.dataset.default;
		}

		this.preview(checkbox.form);

	}

	/**
	 * Une demande à la fois, la dernière saisie l'emportant : une date tapée au clavier change à
	 * chaque chiffre, et deux réponses croisées laisseraient à l'écran celle d'une date dépassée. Une
	 * demande arrivée pendant une autre est rejouée à son retour, sur le formulaire tel qu'il est
	 * alors. Le verrou a sa portée, pour qu'« Enregistrer » ne se heurte pas à un aperçu en cours.
	 */
	static preview(form) {

		if(form.dataset.previewPending !== undefined) {
			form.dataset.previewAgain = '';
			return;
		}

		form.dataset.previewPending = '';

		new Ajax.Query(form)
			.lockAs('preview')
			.method('post')
			.url('/learning/course:doSharePreview')
			.body(new FormData(form))
			.fetch()
			.then(() => this.previewDone(form), () => this.previewDone(form));

	}

	static previewDone(form) {

		delete form.dataset.previewPending;

		if(form.dataset.previewAgain !== undefined) {
			delete form.dataset.previewAgain;
			this.preview(form);
		}

	}

	// Les promotions cochées partent avec la demande : l'e-mail de test est celui que le panneau montre.
	static test(button) {

		new Ajax.Query(button)
			.method('post')
			.url('/learning/course:doShareTestMail')
			.body(new FormData(button.closest('form')))
			.fetch();

	}

}

/**
 * La question de la prise en charge, dans le panneau d'inscription (`EnrollmentUi::create()`) : la
 * demander fait attendre la confirmation du réseau, et le bouton d'envoi le dit en devenant
 * « Envoyer la demande », le titre du panneau et celui de l'onglet avec lui (le calque rend le titre
 * d'avant à sa fermeture, `Lime.History.removeLayer()`). Ses deux mots sont posés par le serveur
 * (`data-label`, `data-label-requested`).
 * `onchange` est porté par le groupe des choix, où remonte le changement de l'un d'eux.
 * La classe ouvre aussi ce panneau à l'arrivée sur la fiche (`openOnArrival()`).
 */
class LearningEnrollment {

	static changeFunding(group) {

		const submit = group.closest('form').qs('[data-label-requested]');
		const requested = (group.qs('input:checked').value === '1');
		const label = requested ? submit.dataset.labelRequested : submit.dataset.label;

		submit.textContent = label;
		group.closest('.panel').qs('.panel-title', title => title.textContent = label);
		document.title = label;

	}

	/**
	 * Le panneau ouvert à l'arrivée sur la fiche (`EnrollmentUi::getPanelOnArrival()`). `enroll` est
	 * retiré de l'adresse avant l'ouverture : le calque y revient à la croix, et un rechargement de
	 * la fiche ne doit pas rouvrir le panneau.
	 */
	static openOnArrival(url) {

		const location = new URL(document.location.href);
		location.searchParams.delete('enroll');

		Lime.History.replaceState(location.href);

		new Ajax.Navigation().url(url).fetch();

	}

}

/**
 * La thématique d'une formation, dans ses réglages et dans l'étape « Présentez la formation » : la
 * changer recharge le groupe de la sous-thématique, qui ne propose que celles de la thématique
 * choisie. La liste sert de contexte à la requête, et non le formulaire : le verrou d'`Ajax.Query`
 * désactiverait le bouton d'envoi le temps de la requête, et un envoi tenté pendant ce temps
 * lèverait `LOCK_FAILED` sans rien dire, la formation n'étant pas créée (« Créer la formation »
 * muet, retour du 05/10). L'erreur précédente du formulaire s'efface donc à part. Les deux
 * formulaires ne rangent pas leurs groupes de la même façon : la route reçoit le nombre de colonnes
 * pour rendre le groupe comme ses voisins.
 */
class LearningCourse {

	static changeTheme(select) {

		const form = select.closest('form');
		const id = form.querySelector('[name="id"]');

		const body = {
			theme: select.value,
			columns: form.classList.contains('form-columns') ? 2 : 1
		};

		if(id !== null) {
			body.id = id.value;
		}

		Lime.Alert.hideErrors(form);

		new Ajax.Query(select)
			.url('/learning/course:getSubthemeField')
			.body(body)
			.fetch();

	}

	/**
	 * L'instant où la prochaine date ferme ses inscriptions suit le délai choisi : le serveur a rendu
	 * celui de chaque valeur de la liste (`CourseUi::getEnrollmentEndInstant()`).
	 */
	static changeEnrollmentEndDays(select) {

		select.closest('form').querySelectorAll('[data-enrollment-end-days]').forEach(instant => instant.classList.toggle('hide', instant.dataset.enrollmentEndDays !== select.value));

	}

}

/**
 * L'ajout d'un nouvel encadrant dans un réseau : une adresse saisie l'invite au réseau dans la foulée,
 * et le bouton le dit.
 */
class LearningStaff {

	/**
	 * Le libellé du bouton suit l'adresse du chemin retenu : l'onglet écarté a son `fieldset` désactivé,
	 * son adresse ne part pas et n'invite personne. Appelée à la saisie et au changement d'onglet.
	 */
	static changeEmail(target) {

		const form = target.closest('form');
		const submit = form.querySelector('[type="submit"]');
		const email = form.querySelector('[name="email"]:enabled');

		submit.textContent = (email === null || email.value.trim() === '') ? submit.dataset.add : submit.dataset.invite;

	}

}

/**
 * La case « Constatée » de la vue d'une leçon, dans le suivi des stagiaires : cocher et décocher
 * écrivent aussitôt, et la réponse redessine la ligne du stagiaire, dont l'état a pu changer depuis
 * le chargement. La ligne sert de contexte à la requête, ce qui la verrouille le temps de
 * l'écriture et efface l'erreur précédente. La grille ne porte aucune case : c'est le seul appelant.
 */
class LearningTrack {

	static check(checkbox) {

		new Ajax.Query(checkbox.closest('.util-table-row'))
			.url(checkbox.checked ? '/learning/progress:doCheck' : '/learning/progress:doUncheck')
			.body({
				id: checkbox.dataset.course,
				lesson: checkbox.dataset.lesson,
				user: checkbox.dataset.user
			})
			.fetch();

	}

}

/**
 * La case « Présente » de la liste des inscrits d'une date finie (lot L8e) : cocher et décocher
 * écrivent aussitôt, et la réponse redessine la ligne et le compte des présentes sous le titre. La
 * ligne sert de contexte à la requête, comme pour `LearningTrack.check()`.
 */
class LearningDate {

	/**
	 * Le panneau du déplacement redessine ce qui suit la date (`doMovePreview`). Le choix d'une date ne
	 * poste qu'elle : le statut VIVEA et le prix posés pour une date ne valent pas pour une autre, qui
	 * repart de ceux de la personne. Un changement dans ce qui suit poste le formulaire entier.
	 */
	static changeMoveDate(input) {

		const form = input.form;

		LearningDate.previewMove(form, () => ({
			id: form.qs('[name="id"]').value,
			date: input.value
		}));

	}

	static changeMoveDetail(detail) {

		const form = detail.closest('form');

		LearningDate.previewMove(form, () => new FormData(form));

	}

	/**
	 * Une demande à la fois, la dernière l'emportant, comme `LearningShare.preview()` : la dernière
	 * demande arrivée pendant une autre est rejouée à son retour, sur le formulaire tel qu'il est
	 * alors. Le verrou a sa portée, pour que « Déplacer » ne se heurte pas à un aperçu en cours.
	 */
	static previewMove(form, getBody) {

		if(form.movePreviewPending) {
			form.movePreviewAgain = getBody;
			return;
		}

		form.movePreviewPending = true;

		const done = () => {

			form.movePreviewPending = false;

			const again = form.movePreviewAgain;

			if(again !== undefined) {
				delete form.movePreviewAgain;
				LearningDate.previewMove(form, again);
			}

		};

		new Ajax.Query(form)
			.lockAs('preview')
			.method('post')
			.url('/learning/dateEnrollment:doMovePreview')
			.body(getBody())
			.fetch()
			.then(done, done);

	}

	/**
	 * « Je ne sais pas » compte comme finançable (`DateEnrollment::VIVEA_UNSURE`) : le formulaire
	 * d'inscription le traite comme la réponse finançable.
	 */
	static isViveaFarmer(vivea) {
		return (vivea === 'farmer' || vivea === 'unsure');
	}

	/**
	 * Les deux questions VIVEA suivent la réponse d'avant : la première pour une personne finançable,
	 * la seconde pour qui a déjà suivi une formation. L'engagement d'annuler au plus tôt ne se demande
	 * qu'à une personne finançable.
	 */
	static changeVivea(field) {

		const form = field.closest('form');

		const value = (name) => form.querySelector('[name="'+ name +'"]:checked')?.value;

		const farmer = LearningDate.isViveaFarmer(value('vivea'));

		LearningDate.toggleField(form, 'viveaAlready', farmer);
		LearningDate.toggleField(form, 'viveaChanged', farmer && value('viveaAlready') === '1');
		LearningDate.toggleCommitment(form, 'cancel', farmer);

		LearningDate.changeSubscriptionPrice(field);
		LearningDate.changePaymentDue(field);
		LearningDate.changePersonal(field);

	}

	/**
	 * Les champs personnels suivent ce que l'inscription demande (`DateEnrollment::getPersonalAsked()`,
	 * `Enrollment::getPersonalAsked()`) : tout à une personne finançable ; sinon le téléphone
	 * facultatif, et sur une place qui se paie le statut professionnel exigé, avec l'adresse d'un chef
	 * d'exploitation ou d'un cotisant solidaire. L'équipe qui ajoute une personne voit l'adresse sans
	 * qu'elle s'exige. Une formation en ligne n'a pas de statut professionnel : le téléphone et
	 * l'adresse s'y demandent sur une formation qui se paie. Le champ du téléphone porte ce que les
	 * réponses ne disent pas (`DateEnrollmentUi::getPersonalFields()`).
	 */
	static changePersonal(field) {

		const form = field.closest('form');
		const phone = form.querySelector('[data-personal-paid]');

		if(phone === null) {
			return;
		}

		const vivea = form.querySelector('[name="vivea"]:checked, [name="vivea"][type="hidden"]')?.value;
		const farmer = LearningDate.isViveaFarmer(vivea);
		const online = (phone.dataset.personalOnline === '1');
		const community = (phone.dataset.personalCommunity === '1');
		const paid = (farmer === false && community === false && phone.dataset.personalPaid === '1');

		const star = (name, visible) => form.querySelector('[data-wrapper="'+ name +'"] .form-asterisk')?.classList.toggle('hide', visible === false);

		LearningDate.toggleField(form, 'birthDate', farmer);
		LearningDate.toggleField(form, 'sex', farmer);

		if(online) {

			LearningDate.toggleField(form, 'phone', farmer || paid);
			LearningDate.toggleField(form, 'deliveryAddress', farmer || paid);

			return;

		}

		star('phone', farmer);

		const none = form.querySelector('[data-trainee="none"]');
		const other = form.querySelector('[data-trainee="other"]');

		[[none, farmer === false && paid === false], [other, paid]].forEach(([input, visible]) => {

			input.closest('.field-radio-group-item').classList.toggle('hide', visible === false);
			input.disabled = (visible === false);

			if(visible === false) {
				input.checked = false;
			}

		});

		if(
			none.disabled === false &&
			form.querySelector('[name="trainee"]:checked') === null
		) {
			none.checked = true;
		}

		star('trainee', farmer || paid);

		const professional = ['farmer', 'solidarity'].includes(form.querySelector('[name="trainee"]:checked')?.value);

		LearningDate.toggleField(form, 'deliveryAddress', farmer || community || (paid && professional));
		star('deliveryAddress', farmer || (paid && professional));

	}

	/**
	 * L'adresse préremplie par le siège d'une structure suit « Au nom de » tant que la personne ne l'a
	 * pas modifiée : elle prend celle de la structure cochée, ou se vide à titre personnel. Modifiée,
	 * elle reste telle quelle (`DateEnrollmentUi::getPersonalDetailFields()`).
	 */
	static changeStructureAddress(field) {

		const form = field.closest('form');
		const info = form.querySelector('[data-structure-address]');
		// `oninput` est posé sur le groupe des radios : la structure est celle qui est cochée.
		const checked = form.querySelector('[name="structure"]:checked');

		if(info === null || checked === null || checked.dataset.address === undefined) {
			return;
		}

		const inputs = ['deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity'].map(name => form.querySelector('[name="'+ name +'"]'));

		if(inputs.includes(null)) {
			return;
		}

		const previous = JSON.parse(info.dataset.structureAddress);
		const untouched = inputs.every((input, index) => input.value === previous[index]);

		if(untouched === false) {
			return;
		}

		const address = JSON.parse(checked.dataset.address);

		inputs.forEach((input, index) => input.value = address[index]);

		info.dataset.structureAddress = checked.dataset.address;
		info.querySelector('[data-structure-address-name]').textContent = checked.closest('.field-radio-group-item').textContent.trim();
		info.classList.toggle('hide', address[3] === '');

	}

	/**
	 * Le prix d'une formation qui a un prix abonné suit les réponses
	 * (`DateEnrollmentUi::getSubscriptionPriceField()`) : VIVEA d'abord, comme le prix écrit, puis la
	 * structure abonnée, qui paie le prix abonné tant que le statut n'est pas choisi, puis le statut
	 * encore à choisir, enfin la structure choisie.
	 */
	static changeSubscriptionPrice(field) {

		const form = field.closest('form');
		const wrapper = form.querySelector('[data-wrapper="subscriptionPrice"]');

		if(wrapper === null) {
			return;
		}

		const structure = form.querySelector('[name="structure"][type="radio"]')
			? form.querySelector('[name="structure"]:checked')?.value
			: (form.querySelector('[name="structure"]')?.value ?? '');

		let key;

		if(structure === undefined) {
			key = 'choose';
		} else if(structure === '') {
			key = 'personal';
		} else {
			key = 'structure-'+ structure;
		}

		if(wrapper.querySelector('[data-subscription-price="farmer"]') !== null) {

			const vivea = form.querySelector('[name="vivea"]:checked')?.value;
			const subscribed = (wrapper.querySelector('[data-subscription-price="'+ key +'"]')?.dataset.subscribed === '1');

			if(LearningDate.isViveaFarmer(vivea)) {
				key = 'farmer';
			} else if(vivea === undefined && subscribed === false) {
				key = 'vivea';
			}

		}

		wrapper.qsa('[data-subscription-price]', price => price.classList.toggle('hide', price.dataset.subscriptionPrice !== key));

		LearningDate.changePaymentDue(field);

	}

	/**
	 * Le rappel du paiement (`DateEnrollmentUi::getPaymentDueNotice()`) ne se lit que par qui paiera :
	 * sur une date qui a un prix abonné, quand le prix montré est un montant à régler
	 * (`changeSubscriptionPrice()`), le rappel du prix abonné pour une structure abonnée et celui de
	 * l'autre public sinon, et aucun sur un prix gratuit, financé ou encore à décider ; ailleurs, quand
	 * le statut VIVEA choisi est non finançable, ou qu'il n'y a pas de statut à choisir. Sur un réseau
	 * qui confirme, la note de la demande et le libellé du bouton suivent : une place payée est
	 * confirmée par son paiement, une place gratuite ou financée est une demande.
	 */
	static changePaymentDue(field) {

		const form = field.closest('form');
		const notices = form.querySelectorAll('[data-payment-due]');

		if(notices.length === 0) {
			return;
		}

		const wrapper = form.querySelector('[data-wrapper="subscriptionPrice"]');

		// Le rappel à montrer, 'public' ou 'subscribed', null quand il n'y a rien à régler
		let type;

		if(wrapper !== null) {

			const key = wrapper.querySelector('[data-subscription-price]:not(.hide)')?.dataset.subscriptionPrice ?? '';
			const subscribed = (wrapper.querySelector('[data-subscription-price="'+ key +'"]')?.dataset.subscribed === '1');

			if(key === 'personal' || (key.startsWith('structure-') && subscribed === false)) {
				type = 'public';
			} else if(key.startsWith('structure-')) {
				type = 'subscribed';
			} else {
				type = null;
			}

		} else if(form.querySelector('[name="vivea"][type="radio"]') !== null) {
			type = (form.querySelector('[name="vivea"]:checked')?.value === 'public') ? 'public' : null;
		} else {
			type = 'public';
		}

		notices.forEach(notice => notice.classList.toggle('hide', notice.dataset.paymentDue !== type));

		// Un prix abonné à 0 n'a pas de rappel : la place est gratuite
		const due = (type !== null && form.querySelector('[data-payment-due="'+ type +'"]') !== null);

		// Sur un réseau qui confirme chaque inscription, une place payée est confirmée au paiement : la note
		// d'une demande ne vaut que pour une place gratuite ou financée, et le bouton suit. Le libellé se pose
		// par innerHTML, déjà encodé par le serveur.
		form.querySelector('[data-payment-free]')?.classList.toggle('hide', due);

		const submit = form.querySelector('[data-label-due]');

		if(submit !== null) {
			submit.innerHTML = due ? submit.dataset.labelDue : submit.dataset.labelFree;
		}

	}

	/**
	 * Les mêmes questions dans le panneau où l'équipe ajoute une personne, qui n'a pas d'engagements :
	 * la case d'annulation au plus tôt reste à la personne. Le prix y suit le statut.
	 */
	static changeViveaByCommunity(field) {

		const form = field.closest('form');

		const value = (name) => form.querySelector('[name="'+ name +'"]:checked')?.value;

		const farmer = (value('vivea') === 'farmer');

		LearningDate.toggleField(form, 'viveaAlready', farmer);
		LearningDate.toggleField(form, 'viveaChanged', farmer && value('viveaAlready') === '1');

		LearningDate.changeViveaPrice(field);
		LearningDate.changePersonal(field);

	}

	/**
	 * Le blocage et le plafond ne valent que pour une personne finançable : en non finançable, le suivi
	 * VIVEA les retire (`DateEnrollmentLib::updateVivea()`), donc l'écran ne les propose pas.
	 */
	static changeViveaTracking(field) {

		const form = field.closest('form');

		const farmer = (form.querySelector('[name="vivea"]:checked')?.value === 'farmer');

		LearningDate.toggleField(form, 'viveaBlock', farmer);
		LearningDate.toggleField(form, 'viveaCapped', farmer);

	}

	/**
	 * Le prix suit le statut VIVEA tant que l'équipe ne l'a pas écrit : rien pour une personne
	 * finançable, celui de la date pour les autres (`DateEnrollmentLib::getPriceForNew()`).
	 */
	static changeViveaPrice(field) {

		const form = field.closest('form');
		const price = form.querySelector('[name="price"]');

		if(price === null || price.dataset.edited === '1') {
			return;
		}

		const farmer = (form.querySelector('[name="vivea"]:checked')?.value === 'farmer');

		price.value = farmer ? '0' : (price.dataset.pricePublic ?? '');

		LearningDate.changePrice(price);

	}

	/**
	 * L'envoi du lien de paiement ne se propose que pour un prix à payer.
	 */
	static changePrice(field) {

		const form = field.closest('form');

		if(form.querySelector('[data-wrapper="sendPayment"]') === null) {
			return;
		}

		const price = parseFloat(field.value.replace(',', '.'));

		LearningDate.toggleField(form, 'sendPayment', price > 0);

	}

	/**
	 * Un champ écarté se désactive : masqué, son `required` bloquerait l'envoi, et il ne se poste pas,
	 * donc `build()` le lit vide et son contrôle ne refuse pas une valeur que l'écran ne montre plus.
	 */
	static toggleField(form, name, visible) {

		const wrapper = form.querySelector('[data-wrapper="'+ name +'"]');

		wrapper.classList.toggle('hide', visible === false);
		wrapper.qsa('input', input => input.disabled = (visible === false));

	}

	/**
	 * Une case du bloc des engagements s'écarte comme un champ (`toggleField()`), mais seule : le bloc
	 * forme un seul groupe, que les autres cases gardent.
	 */
	static toggleCommitment(form, value, visible) {

		const input = form.querySelector('[name="commitment[]"][value="'+ value +'"]');

		input.closest('.field-radio-group-item').classList.toggle('hide', visible === false);
		input.disabled = (visible === false);

	}

	/**
	 * Les places finançables et la liste d'attente suivent les financeurs que la date lit : ceux de
	 * la formation tant qu'elle la suit, les cases cochées une fois personnalisée, aucune case
	 * voulant dire aucun financeur (`Date::getFunding()`).
	 */
	static changeFunding(field) {

		const form = field.closest('form');

		const vivea = (form.qs('[name="priceCustom"]:checked')?.value === '1')
			? Array.from(field.querySelectorAll('[name="funding[]"]:checked')).some(input => input.value === field.dataset.vivea)
			: (field.dataset.viveaCourse === '1');

		LearningDate.toggleField(form, 'seatsVivea', vivea);
		LearningDate.toggleField(form, 'waitingList', vivea);

	}

	/**
	 * Le financement que la date lit change de source : ses propres cases sur oui, celles de la
	 * formation sur non.
	 */
	static changePriceCustom(input) {

		LearningDate.changeFunding(input.closest('form').qs('[data-vivea-course]'));

	}

	/**
	 * Les horaires des trois boutons qui ajoutent une séance (`DateSequenceUi::getField()`).
	 */
	static presets = {
		day: ['09:30', '17:00'],
		morning: ['09:30', '12:30'],
		afternoon: ['14:00', '17:00']
	};

	/**
	 * Ajoute une séance préréglée sous les autres, dans le mode et au lieu de la dernière. Journée et
	 * Matin se posent le lendemain de la dernière séance ; Après-midi le même jour quand aucune séance
	 * n'en occupe déjà l'après-midi, sinon le lendemain. Sans séance avant elle, la ligne garde le
	 * mode du gabarit et attend son jour. La ligne prend l'index qui suit le dernier donné
	 * (`data-index`), jamais le nombre de lignes : après un retrait, deux lignes porteraient le même
	 * index, et le refus de l'une s'afficherait sous l'autre.
	 */
	static add(button, preset) {

		// Les boutons suivent la liste, le gabarit les suit (`DateSequenceUi::getField()`).
		const buttons = button.parentElement;
		const list = buttons.previousElementSibling;
		const index = parseInt(list.dataset.index);

		const rows = Array.from(list.children);
		const last = rows.length > 0 ? rows[rows.length - 1] : null;

		list.dataset.index = index + 1;
		list.insertAdjacentHTML('beforeend', buttons.nextElementSibling.innerHTML.replaceAll('__i__', index));

		const row = list.lastElementChild;
		const [start, end] = LearningDate.presets[preset];

		row.qs('[name="startAt[' + index + '][time]"]').value = start;
		row.qs('[name="endAt[' + index + '][time]"]').value = end;

		if(last !== null) {

			const lastDay = LearningDate.getRowValue(last, 'startAt', '[date]');

			if(lastDay !== '') {

				const afternoonTaken = rows.some(other =>
					LearningDate.getRowValue(other, 'startAt', '[date]') === lastDay && (
						LearningDate.getRowValue(other, 'endAt', '[time]') > '13:00' ||
						LearningDate.getRowValue(other, 'startAt', '[time]') >= '12:00'
					)
				);

				row.qs('[name="startAt[' + index + '][date]"]').value = (preset === 'afternoon' && afternoonTaken === false) ?
					lastDay :
					LearningDate.getNextDay(lastDay);

			}

			row.qs('[name="mode[' + index + ']"]').value = LearningDate.getRowValue(last, 'mode', '');
			row.qs('[name="place[' + index + ']"]').value = LearningDate.getRowValue(last, 'place', '');

		}

		LearningDate.changeMode(row.qs('[name="mode[' + index + ']"]'));
		LearningDate.updateSchedule(row);

		row.qs('input[type="date"]').focus();

	}

	static remove(link) {

		const form = link.closest('form');

		link.closest('.onboarding-row').remove();

		LearningDate.updateLink(form);
		LearningDate.updateSchedule(form);

	}

	/**
	 * La valeur d'un champ d'une ligne, nommé `<propriété>[<index>]<suite>` : l'index se lit sur le
	 * champ caché `sequences[]` de la ligne.
	 */
	static getRowValue(row, property, suffix) {

		const index = row.qs('[name="sequences[]"]').value;

		return row.qs('[name="' + property + '[' + index + ']' + suffix + '"]').value;

	}

	/**
	 * Le lendemain d'un jour `AAAA-MM-JJ`, compté en UTC, que le changement d'heure ne décale pas.
	 */
	static getNextDay(day) {

		const date = new Date(Date.UTC(parseInt(day.substring(0, 4)), parseInt(day.substring(5, 7)) - 1, parseInt(day.substring(8, 10)) + 1));

		return date.toISOString().substring(0, 10);

	}

	/**
	 * Le lieu ne se demande qu'en présentiel, le lien de la visio que lorsqu'une séance au moins
	 * l'est. Le lieu masqué garde sa saisie, que la ligne retrouve si elle revient en présentiel.
	 */
	static changeMode(select) {

		const row = select.closest('.onboarding-row');

		row.qs('[data-wrapper^="place["]').classList.toggle('hide', select.value !== 'onsite');

		LearningDate.updateLink(select.closest('form'));

	}

	static updateLink(form) {

		const remote = Array.from(form.querySelectorAll('[name^="mode["]')).some(select => select.value === 'remote');

		form.querySelectorAll('[data-wrapper="link"], [data-wrapper="sharedFolderUrl"]').forEach(wrapper => wrapper.classList.toggle('hide', remote === false));

	}

	/**
	 * La case de la duplication d'une date (`DateUi::getDuplicateLinks()`) remplit les champs des liens
	 * avec ceux de la date copiée, ou les vide. Elle ne porte que les liens que cette date avait.
	 */
	static copyLinks(checkbox) {

		const form = checkbox.form;

		[
			['link', checkbox.dataset.link],
			['sharedFolderUrl', checkbox.dataset.sharedFolderUrl],
			['externalUrl', checkbox.dataset.externalUrl]
		].forEach(([name, value]) => {

			if(value !== undefined) {
				form.qs('[name="'+ name +'"]').value = checkbox.checked ? value : '';
			}

		});

	}

	/**
	 * La durée que donnent les séances, montrée en indication dans le champ « Durée de formation »
	 * tant qu'il est vide (`data-schedule`, posé par `DateUi::p('minutes')`) : elle suit les jours et
	 * les horaires à chaque saisie. Le champ en édition rapide n'a pas de séances à côté de lui, et
	 * garde l'indication du serveur. L'avertissement d'un jour passé suit les mêmes saisies
	 * (`updatePast()`), y compris sans champ de durée.
	 */
	static updateSchedule(element) {

		const form = element.tagName === 'FORM' ? element : element.closest('form');
		const minutes = form.qs('[data-schedule]');

		LearningDate.updatePast(form);

		if(minutes === null) {
			return;
		}

		const rows = Array.from(form.querySelectorAll('.learning-date-sequences > .onboarding-row'));

		const sequences = rows.map(row => [
			LearningDate.getRowValue(row, 'startAt', '[date]'),
			LearningDate.getRowValue(row, 'startAt', '[time]'),
			LearningDate.getRowValue(row, 'endAt', '[time]')
		]);

		const day = rows.length > 0 ? rows[0].qs('input[type="date"]') : null;

		minutes.placeholder = day === null ? '' : LearningDate.getScheduleHours(sequences, day.min, day.max);

	}

	/**
	 * L'avertissement d'un jour passé (`DateUi::getSequencesPast()`) se montre dès qu'un jour saisi
	 * précède celui du serveur, et se cache sinon. Appelé par `updateSchedule()` à chaque saisie,
	 * ajout ou retrait d'une séance, et au rendu.
	 */
	static updatePast(element) {

		const form = element.tagName === 'FORM' ? element : element.closest('form');
		const warning = form.qs('[data-sequences-past]');

		if(warning === null) {
			return;
		}

		const days = Array.from(form.querySelectorAll('.learning-date-sequences input[type="date"]'));
		const past = days.length > 0 && LearningDate.isPast(days.map(day => day.value), days[0].min, warning.dataset.sequencesPast);

		warning.closest('[data-wrapper="sequences-past"]').classList.toggle('hide', past === false);

	}

	/**
	 * Un jour au moins précède `today`. Un jour vide ne compte pas, ni un jour sous la borne basse du
	 * champ (`min`, posé par `FormUi::date()`) : c'est une année en cours de frappe, qui vaut 0002,
	 * puis 0020, puis 0202. `test/DateForm.t.php` joue ce calcul.
	 */
	static isPast(days, min, today) {

		return days.some(day => day !== '' && day >= min && day < today);

	}

	/**
	 * Le même calcul que `Date::getScheduleMinutesProposed()` et le même arrondi que
	 * `DateUi::getHoursPlaceholder()` : la somme des heures des séances, chacune de son début à sa
	 * fin, une séance qui finit avant de commencer ne comptant rien. Rien tant qu'une saisie manque,
	 * ni tant qu'un jour sort des bornes que le champ porte (`min` et `max`, posés par
	 * `FormUi::date()`) : une année en cours de frappe vaut 0002, puis 0020, puis 0202. Rien non plus
	 * quand les séances ne comptent aucune heure. `test/DateForm.t.php` joue les deux calculs sur les
	 * mêmes horaires.
	 */
	static getScheduleHours(sequences, min, max) {

		if(sequences.length === 0) {
			return '';
		}

		const getMinutes = time => parseInt(time.substring(0, 2)) * 60 + parseInt(time.substring(3, 5));

		let minutes = 0;

		for(const [day, start, end] of sequences) {

			if(day === '' || start === '' || end === '') {
				return '';
			}

			if(day < min || day > max) {
				return '';
			}

			minutes += Math.max(0, getMinutes(end) - getMinutes(start));

		}

		if(minutes === 0) {
			return '';
		}

		// Un texte et non une valeur : la virgule et l'espace insécable des milliers de `TextUi::number()`, à la
		// place de l'espace fine que le français du navigateur y met.
		return (Math.round(minutes / 60 * 100) / 100).toLocaleString('fr-FR').replaceAll('\u202F', '\u00A0');

	}

}

/**
 * Le dépôt de la feuille signée d'une date, dès que les fichiers sont choisis. Le serveur reçoit un
 * fichier par requête : plusieurs fichiers choisis d'un coup partent l'un après l'autre, chacun
 * attendant la réponse du précédent, qui a remplacé la section et son contexte. Un fichier refusé
 * (trop lourd, d'un autre type, au-delà du dixième) n'arrête pas les suivants, que le serveur juge
 * chacun. Le champ est vidé aussitôt, pour que le même choix redéclenche `change`.
 */
class LearningDateSheet {

	static async upload(input) {

		if(input.files.length === 0) {
			return;
		}

		const files = Array.from(input.files);
		const url = input.dataset.url;
		const date = input.dataset.date;
		const sizeMax = parseInt(input.dataset.sizeMax);
		const sizeError = input.dataset.sizeError;

		input.value = '';
		input.disabled = true;

		for(const file of files) {

			// Au-delà de la limite de nginx, la requête s'arrête avant PHP et ne revient qu'en 413, sans
			// message : le poids se juge donc aussi ici, le serveur gardant le dernier mot.
			if(file.size > sizeMax) {
				Lime.Alert.showStaticError(sizeError);
				continue;
			}

			const body = new FormData();
			body.append('date', date);
			body.append('file', file);

			// La section est relue à chaque envoi : la réponse du précédent l'a remplacée.
			const section = document.getElementById('learning-date-sheets');

			if(section === null) {
				return;
			}

			try {
				await new Ajax.Query(section)
					.url(url)
					.body(body)
					.fetch();
			} catch(e) {
				// L'échec a déjà été affiché par la chaîne d'erreur ; le fichier suivant part quand même.
			}

		}

		// Le champ d'origine a pu être remplacé par une réponse, qui en porte un neuf : on ne rouvre
		// que s'il est encore dans le document.
		if(input.isConnected) {
			input.disabled = false;
		}

	}

}

/**
 * Le panneau des documents de fin de formation d'une date que VIVEA finance (`DateCertificateUi::getPanel()`) :
 * le PDF part seul, hors du formulaire de l'envoi, pour ne pas perdre le lien du replay en cours de
 * saisie, et le bouton d'envoi se recompte à chaque choix et à chaque saisie du replay, sur les règles
 * de `DateCertificateUi::getSubmit()`.
 */
class LearningDateCertificate {

	static async upload(input) {

		if(input.files.length === 0) {
			return;
		}

		const file = input.files[0];

		input.value = '';

		// Au-delà de la limite de nginx, la requête s'arrête avant PHP et ne revient qu'en 413, sans
		// message : le poids se juge donc aussi ici, le serveur gardant le dernier mot.
		if(file.size > parseInt(input.dataset.sizeMax)) {
			Lime.Alert.showStaticError(input.dataset.sizeError);
			return;
		}

		const body = new FormData();
		body.append('id', input.dataset.id);
		body.append('file', file);

		try {
			await new Ajax.Query(document.getElementById('learning-date-closing-file'))
				.url(input.dataset.url)
				.body(body)
				.fetch();
		} catch(e) {
			// L'échec a déjà été affiché par la chaîne d'erreur.
		}

		// Le serveur redessine les lignes et le bouton sur le replay enregistré, pas sur celui en cours de saisie.
		LearningDateCertificate.count();
		LearningDateCertificate.preview();

	}

	/**
	 * L'e-mail du panneau suit le replay saisi (`doClosingPreview`), sans rien enregistrer.
	 */
	static async preview() {

		const form = document.getElementById('learning-date-closing');

		const body = new FormData();
		body.append('id', form.qs('[name="id"]').value);
		body.append('replayUrl', form.qs('[name="replayUrl"]').value.trim());

		try {
			await new Ajax.Query(form)
				.lockAs('preview')
				.method('post')
				.url('/learning/date:doClosingPreview')
				.body(body)
				.fetch();
		} catch(e) {
			// L'échec a déjà été affiché par la chaîne d'erreur.
		}

	}

	static count() {

		const submit = document.getElementById('learning-date-closing-submit');

		if(submit === null) {
			return;
		}

		let recipients = 0;
		let certificates = 0;
		let choices = 0;

		// Sans replay, une place sans page ne reçoit rien, et son choix le dit.
		const replay = (qs('#learning-date-closing [name="replayUrl"]').value.trim() !== '');

		document.querySelectorAll('#learning-date-closing-pages tr[data-closing-state]').forEach(row => {

			const select = row.querySelector('select');
			const mailed = (row.dataset.closingMailed === '1');
			const label = replay ? row.dataset.labelReplay : row.dataset.labelNone;

			row.querySelectorAll('option[value="replay"], [data-closing="none"]').forEach(node => node.textContent = label);

			if(select !== null) {

				if(select.value === '') {
					choices++;
				} else if(select.value === 'replay') {
					recipients += (replay && mailed === false) ? 1 : 0;
				} else {
					recipients++;
					certificates++;
				}

			} else if(row.dataset.closingState === 'found') {
				recipients++;
				certificates++;
			} else if(replay && mailed === false) {
				recipients++;
			}

		});

		const label = (count, key) => submit.dataset[key + (count > 1 ? 'Many' : 'One')].replace('{count}', count);

		// Sans le PDF du premier envoi, rien ne part, et l'annotation posée par le serveur le dit déjà.
		if(submit.dataset.file === '0') {
			return;
		}

		submit.querySelector('[data-closing="label"]').textContent = label(recipients, 'label');
		submit.querySelector('button').disabled = (choices > 0 || recipients === 0);

		if(choices > 0) {
			submit.querySelector('[data-closing="annotation"]').textContent = label(choices, 'choices');
		} else if(recipients === 0) {
			submit.querySelector('[data-closing="annotation"]').textContent = submit.dataset.nobody;
		} else if(certificates > 0) {
			submit.querySelector('[data-closing="annotation"]').textContent = label(certificates, 'certificates');
		} else {
			// Un envoi de replay seul ne compte aucun certificat : « dont 0 » ne dirait rien.
			submit.querySelector('[data-closing="annotation"]').textContent = '';
		}

	}

}

/**
 * L'écran d'édition d'une leçon (`LessonUi::getEdition()`). Le panneau « Modifier la leçon » ramène
 * sur l'onglet d'où sa roue est cliquée : le lien de la roue porte cet onglet (`origin`), que le
 * panneau reposte.
 */
class LearningLesson {

	// Le délégué de navigation lit un lien en capture, avant tout `onclick` posé sur lui : l'origine
	// s'écrit quand l'onglet change, et non quand la roue est cliquée.
	static updateOrigin() {

		const origin = qs('[id^="learning-lesson-tab-"].selected').dataset.tab;

		qs('a[href^="/learning/lesson:updateSettings"]', gear => gear.setAttribute('href', gear.getAttribute('href').setArgument('origin', origin)));

	}

	// `innerHtml` sur un `.tab-item` ne relance pas le repli de sa rangée : `renderInner()` ne rend que
	// les éléments insérés, et un libellé sans compteur n'en porte aucun. Le repli se relance donc depuis
	// la tête d'onglet, dont la rangée peut être dans la tête d'un groupe et non sous le `.tabs` des
	// panneaux.
	static refreshTabs() {

		qs('#learning-lesson-tab-content', tab => Lime.TabFold.refresh([tab.firstParent('.tabs-h-fold')]));

	}

}

/**
 * La carte de la vidéo d'une leçon (`LessonUi::getVideoCard()`), dont le titre mène aux étapes. La
 * page porte une `<base>`, contre laquelle une ancre seule se résout en l'accueil du site : le
 * défilement se fait ici, jusqu'à la Section qui porte les étapes quand elles en ont une, sous la
 * barre collée (`scroll-margin-top`, `learning.css`).
 */
class LearningVideoCard {

	static toSteps(event) {

		event.preventDefault();

		qs('#learning-lesson-steps', steps => (steps.closest('.block-section') ?? steps).scrollIntoView());

	}

}

/**
 * Un bloc à onglets d'une leçon (`BlockTypeUi::renderComposite()`) s'ouvre sur l'onglet choisi à la
 * leçon d'avant, quand il en a un du même libellé : le choix se retient par son libellé, les onglets
 * de deux leçons n'ayant pas le même identifiant, et pour la seule formation de la leçon
 * (`LessonUi::getBody()`), le temps de l'onglet du navigateur. Le stockage peut être refusé (navigation
 * privée, données bloquées) : la leçon s'ouvre alors sur son premier onglet, comme avant.
 */
class LearningLessonTabs {

	static ITEMS = '.block-list .tabs > .tabs-item > .tab-item[data-tab]';

	static listening = false;

	static start(band) {

		LearningLessonTabs.listen();

		const label = LearningLessonTabs.read(band.dataset.course);

		if(label === null) {
			return;
		}

		band.qsa(LearningLessonTabs.ITEMS, item => {

			if(
				item.textContent.trim() === label &&
				item.classList.contains('selected') === false
			) {
				Lime.Tab.select(item);
				BlockReveal.tab(item);
			}

		});

	}

	static listen() {

		if(LearningLessonTabs.listening) {
			return;
		}

		LearningLessonTabs.listening = true;

		document.addEventListener('click', e => {

			if(e.target instanceof Element === false) {
				return;
			}

			const item = e.target.closest('.learning-lesson[data-course] '+ LearningLessonTabs.ITEMS);

			if(item !== null) {
				LearningLessonTabs.write(item.firstParent('.learning-lesson').dataset.course, item.textContent.trim());
			}

		});

	}

	static read(course) {

		try {
			return sessionStorage.getItem('learning-lesson-tab-'+ course);
		} catch(e) {
			return null;
		}

	}

	static write(course, label) {

		try {
			sessionStorage.setItem('learning-lesson-tab-'+ course, label);
		} catch(e) {
		}

	}

}

/**
 * La colonne des leçons masquée ou non au bureau (`LessonUi::getSide()`, `util-layout-aside-hidden`),
 * choix que le navigateur garde d'une leçon à l'autre, toutes formations confondues. L'état se pose
 * par `onrender`, comme `BankAnnotation` : avant la première peinture en navigation ajax, en fin
 * d'analyse au chargement complet. Le stockage peut être refusé (navigation privée, données
 * bloquées) : la colonne reste alors affichée.
 */
class LearningLessonSide {

	static storageKey = 'learning-lesson-side-hidden';

	static isHidden() {

		try {
			return localStorage.getItem(LearningLessonSide.storageKey) === '1';
		} catch(e) {
			return false;
		}

	}

	static store(hidden) {

		try {
			if(hidden) {
				localStorage.setItem(LearningLessonSide.storageKey, '1');
			} else {
				localStorage.removeItem(LearningLessonSide.storageKey);
			}
		} catch(e) {
		}

	}

	/**
	 * Le bouton est dans la bande, hors de la mise en page qui porte l'état
	 * (`LessonUi::getSideToggle()`) : son libellé bascule ici, avec la colonne.
	 */
	static restore(layout) {
		LearningLessonSide.apply(layout, LearningLessonSide.isHidden());
	}

	static apply(layout, hidden) {
		layout.classList.toggle('util-layout-aside-hidden', hidden);
		qs('#learning-lesson-side-toggle', button => button.dataset.side = hidden ? 'hidden' : 'shown');
	}

	/**
	 * L'état courant se lit dans la page et non dans le stockage : un stockage refusé rend toujours
	 * « affichée », et le bouton ne saurait plus la masquer. Le bouton reste en place et garde le focus.
	 */
	static toggle() {

		const side = qs('#learning-lesson-side');
		const layout = side.parentElement;
		const hidden = (layout.classList.contains('util-layout-aside-hidden') === false);

		LearningLessonSide.apply(layout, hidden);
		LearningLessonSide.store(hidden);

	}

}

/**
 * Le panneau d'une question du quiz d'une leçon, du côté de l'auteur. Les lignes des choix
 * s'ajoutent, se retirent et se rangent par `MainFormRows`.
 *
 * « Juste » est un bouton radio ou une case sans nom, selon le type de la question : il pilote le
 * champ caché de sa ligne, `choices[correct][<rang>]`, que le formulaire poste toujours. Les boutons
 * radio n'ont pas de nom commun, pour que rien d'autre que le champ caché ne parte : leur exclusion
 * mutuelle se fait donc ici.
 */
class LearningQuiz {

	static check(input) {

		const table = input.firstParent('.learning-table-choice');

		if(input.type === 'radio') {

			table.qsa('[data-form-row]', row => {

				const other = row.qs('.util-checkbox input:not([type="hidden"])');

				if(other !== input) {
					other.checked = false;
				}

			});

		}

		LearningQuiz.synchronize(table);

	}

	/**
	 * Le type change la marque de chaque ligne, et celle du gabarit des lignes à venir. Une question à
	 * une seule réponse n'en garde qu'une juste, la première cochée : les autres se décochent sous les
	 * yeux de l'auteur, plutôt qu'un refus à l'enregistrement.
	 */
	static changeType(group) {

		const checked = group.qs('input:checked');

		if(checked === null) {
			return;
		}

		const table = group.firstParent('form').qs('.learning-table-choice');
		const type = (checked.value === 'multiple') ? 'checkbox' : 'radio';

		qs('#learning-choice-template').content.qs('.util-checkbox input:not([type="hidden"])').type = type;

		let found = false;

		table.qsa('[data-form-row] .util-checkbox input:not([type="hidden"])', input => {

			input.type = type;

			if(type === 'radio' && input.checked) {
				input.checked = (found === false);
				found = true;
			}

		});

		LearningQuiz.synchronize(table);

	}

	static synchronize(table) {

		table.qsa('[data-form-row]', row => {
			row.qs('[data-choice-correct]').value = row.qs('.util-checkbox input:not([type="hidden"])').checked ? '1' : '0';
		});

	}

}

/**
 * Le panneau d'une question d'inscription : les choix (`\main\FormRowsUi`) ne se montrent qu'à une
 * question à choix.
 */
class LearningEnrollmentQuestion {

	static changeType(group) {

		const checked = group.qs('input:checked');

		if(checked === null) {
			return;
		}

		const form = group.firstParent('form');

		form.qs('[data-wrapper="choices"]').classList.toggle('hide', ['single', 'multiple'].includes(checked.value) === false);

		// Les bouts d'une échelle et « Autre » n'existent qu'au questionnaire.
		form.qs('[data-wrapper~="scaleLow"]')?.classList.toggle('hide', checked.value !== 'scale');
		form.qs('[data-wrapper="other"]')?.classList.toggle('hide', checked.value !== 'single');

	}

}

/**
 * Les objectifs d'une formation dans « Modifier la fiche technique », des lignes de formulaire
 * (`\main\FormRowsUi`) dont chaque libellé passe à la ligne dans son champ.
 */
class LearningObjective {

	/**
	 * Une phrase que la proposition a laissée de côté passe dans la liste, en dernière ligne, et
	 * quitte ce qui reste à reprendre.
	 */
	static take(link) {

		const left = link.firstParent('[data-learning-objective-left]');
		const button = left.parentElement.qs('[data-form-template]');

		MainFormRows.add(button);

		const textarea = left.parentElement.qs('[data-form-rows]').lastElementChild.qs('textarea');
		textarea.value = link.dataset.label;
		LearningObjective.size(textarea);

		link.parentElement.remove();

		if(left.qs('[data-label]') === null) {
			left.remove();
		}

	}

	/**
	 * Un objectif tient sur une ligne : Entrée ne la coupe pas.
	 */
	static keydown(event) {

		if(event.key === 'Enter') {
			event.preventDefault();
		}

	}

	/**
	 * La hauteur suit le texte par `field-sizing`, que Firefox ignore : il la reçoit ici, à la frappe.
	 */
	static size(textarea) {

		if(CSS.supports('field-sizing', 'content')) {
			return;
		}

		textarea.style.height = 'auto';
		textarea.style.height = textarea.scrollHeight +'px';

	}

}

/**
 * Le lecteur d'une liste d'étapes (`LessonUi::getReader()`), un par liste qui a une capture, au geste
 * de la maquette des tutoriels. Choisir une étape montre sa capture à côté des étapes ; sous une
 * souris, la survoler la choisit aussi, et elle le reste quand la souris s'en va, sans retour à une
 * étape cliquée. Un clic sur la capture passe à l'étape suivante, la dernière revenant à la première,
 * et le bouton posé sur la capture l'agrandit (`zoom()`). Au doigt, toucher la capture l'agrandit,
 * et la glisser de côté change d'étape. La capture est recopiée de l'étape, qui garde la sienne sous
 * son texte tant que le script n'a pas tourné. Sur une colonne, la
 * capture colle au-dessus des étapes, comme dans la maquette : le défilement ne change pas d'étape, le
 * toucher la choisit.
 * À l'ouverture, la première étape qui a une capture est choisie. Le clic sur l'instant d'une étape la
 * choisit aussi, en plus de lancer la vidéo de la carte (`BlockVideo.jump()`). Un lecteur posé dans un
 * volet ou un onglet s'ouvre et se ferme avec lui.
 *
 * Les gestes s'écoutent sur le lecteur, posé avec lui par `onrender` : ils partent avec la leçon quand
 * une navigation ajax la remplace.
 */
class LearningReader {

	static STEPS = '.learning-reader-text .util-procedure:not(.util-procedure-check, .block-steps-inline) > .util-procedure-step';

	static SUBSTEPS = LearningReader.STEPS +' > .util-procedure-sub > .util-procedure-substep';

	// Un glissé change d'étape au-delà de 40 px, et s'il est nettement plus large que haut : un
	// défilement de la page qui dévie un peu reste un défilement (valeurs de la maquette).
	static SWIPE = 40;

	// Sur une colonne, la vue colle au-dessus des étapes, et une étape ramenée en vue doit tomber sous
	// elle : sa hauteur s'écrit sur le lecteur, que la marge de défilement des étapes lit (`learning.css`).
	static observer = new ResizeObserver(entries => {

		LearningReader.forget();

		entries
			.filter(entry => entry.target.isConnected)
			.forEach(entry => entry.target.parentElement.style.setProperty('--learning-reader-view-height', entry.borderBoxSize[0].blockSize +'px'));

	});

	// Les vues suivies, pour cesser de suivre celles que la navigation retire : une vue retirée alors
	// qu'elle mesurait déjà zéro ne se signale pas, le tri se fait donc à chaque passage (comme `Lime.TabFold`).
	static observed = new Set();

	// La capture de l'étape que la copie de chaque lecteur montre (`select()`, `zoom()`).
	static shown = new WeakMap();

	static observe(view) {
		LearningReader.observed.add(view);
		LearningReader.observer.observe(view);
	}

	static forget() {

		LearningReader.observed.forEach(view => {

			if(view.isConnected === false) {
				LearningReader.observer.unobserve(view);
				LearningReader.observed.delete(view);
			}

		});

	}

	static start(reader) {

		reader.classList.add('learning-reader-ready');

		LearningReader.forget();
		LearningReader.observe(reader.qs('.learning-reader-view'));

		let swipe = null;

		reader.addEventListener('click', e => {

			const button = e.target.closest('.learning-reader-zoom');

			if(button !== null) {
				LearningReader.zoom(reader, button);
				return;
			}

			const capture = e.target.closest('.learning-reader-capture > .block-step-media');

			if(capture !== null) {

				// Ctrl, Cmd et Maj laissent la copie suivre son lien, dans un autre onglet.
				if(EditorZoom.isModifiedClick(e)) {
					return;
				}

				e.preventDefault();

				if(swipe === 'done') {
					swipe = null;
				} else if(matchMedia('(pointer: coarse)').matches) {
					LearningReader.zoom(reader, capture);
				} else {
					LearningReader.move(reader, 1);
				}

				return;

			}

			const node = e.target.closest('.util-procedure-substep, .util-procedure-step');

			if(LearningReader.getNodes(reader).includes(node) === false) {
				return;
			}

			LearningReader.select(reader, LearningReader.getView(reader, node));

		});

		reader.addEventListener('mouseover', e => {

			if(matchMedia('(hover: hover) and (pointer: fine)').matches === false) {
				return;
			}

			const node = e.target.closest('.util-procedure-substep, .util-procedure-step');

			if(LearningReader.getNodes(reader).includes(node) === false) {
				return;
			}

			const step = LearningReader.getView(reader, node);

			if(step.classList.contains('selected') === false || step.qs('.util-procedure-substep.selected') !== null) {
				LearningReader.select(reader, step);
			}

		});

		reader.addEventListener('pointerdown', e => {

			if(e.pointerType !== 'mouse' && e.target.closest('.learning-reader-capture') !== null) {
				swipe = {x: e.clientX, y: e.clientY};
			}

		});

		reader.addEventListener('pointercancel', () => swipe = null);

		reader.addEventListener('pointerup', e => {

			if(swipe === null || swipe === 'done') {
				return;
			}

			const dx = e.clientX - swipe.x;
			const dy = e.clientY - swipe.y;

			swipe = null;

			if(Math.abs(dx) > LearningReader.SWIPE && Math.abs(dx) > Math.abs(dy) * 1.5) {
				swipe = 'done';
				LearningReader.move(reader, dx < 0 ? 1 : -1);
			}

		});

		// Un lien vers une étape la choisit (`BlockReveal.open()`). Le lecteur peut démarrer après que
		// la page s'est rendue à l'adresse : l'étape visée par l'adresse passe alors avant la première.
		reader.addEventListener('blockReveal', e => {

			if(LearningReader.getNodes(reader).includes(e.target)) {
				LearningReader.select(reader, LearningReader.getView(reader, e.target));
			}

		});

		const target = location.hash.startsWith('#section-') ? document.getElementById(location.hash.substring(1)) : null;

		if(target !== null && LearningReader.getNodes(reader).includes(target)) {
			LearningReader.select(reader, LearningReader.getView(reader, target));
			return;
		}

		const step = LearningReader.getViews(reader).find(node => node.qs(':scope > .block-step-media') !== null);

		if(step !== undefined) {
			LearningReader.select(reader, step);
		}

	}

	/**
	 * Les étapes pas à pas du lecteur : un critère d'une liste cochée (`util-procedure-check`) et une
	 * étape qui se lit dans le texte (`block-steps-inline`) n'ouvrent pas de lecteur
	 * (`LessonLib::fillReader()`), et aucun geste ne s'y arrête.
	 */
	static getSteps(reader) {
		return Array.from(reader.qsa(LearningReader.STEPS));
	}

	/**
	 * Ce qu'un geste peut viser : une étape, ou une de ses sous-étapes, lettrées sous elle.
	 */
	static getNodes(reader) {
		return LearningReader.getSteps(reader).concat(Array.from(reader.qsa(LearningReader.SUBSTEPS)));
	}

	/**
	 * Les vues du lecteur, dans l'ordre, comme dans la maquette : une étape qui a sa capture, ou qui n'a
	 * aucune sous-étape à capture, puis chacune de ses sous-étapes à capture.
	 */
	static getViews(reader) {

		return LearningReader.getSteps(reader).flatMap(step => {

			const substeps = Array.from(step.qsa(':scope > .util-procedure-sub > .util-procedure-substep'))
				.filter(node => node.qs(':scope > .block-step-media') !== null);

			return (step.qs(':scope > .block-step-media') !== null || substeps.length === 0) ? [step, ...substeps] : substeps;

		});

	}

	/**
	 * La vue d'une étape ou d'une sous-étape : elle-même si elle en est une, sinon la première vue de
	 * son étape. Le clic sur une étape montre ainsi sa première vue, comme dans la maquette.
	 */
	static getView(reader, node) {

		const views = LearningReader.getViews(reader);

		if(views.includes(node)) {
			return node;
		}

		const step = node.closest('.util-procedure-step');

		return views.find(view => view.closest('.util-procedure-step') === step) ?? step;

	}

	/**
	 * L'agrandi (`EditorZoom`, zoom.js) s'ouvre sur la capture que la copie montre, celle du texte de son
	 * étape, que le lecteur cache : elle seule porte ses `data-zoom` et sa section, dont les captures sont
	 * ses voisines, celles des étapes et des volets que la page ne montre pas comprises. Sur une colonne,
	 * la copie d'une étape précédente reste quand l'étape choisie n'a pas de capture (`select()`) : c'est
	 * elle qu'on touche, et elle qui s'ouvre. Le focus revient à ce qui a ouvert, le bouton ou la copie.
	 */
	static zoom(reader, opener) {
		EditorZoom.open(LearningReader.shown.get(reader), opener);
	}

	/**
	 * Une étape sans capture n'en montre pas, ni le bouton d'agrandissement. Sur une colonne, la vue collée
	 * au-dessus des étapes garde pourtant la dernière capture vue (`learning-reader-capture-stale`,
	 * `learning.css`) : elle ne se replie pas sous le doigt, et les étapes ne remontent pas. La capture
	 * recopiée garde la loupe de l'étape, masquée (`learning.css`) : le bouton du lecteur, posé dans la
	 * même boîte que la capture, reste dans le coin bas droit de l'image, comme dans la maquette.
	 */
	static select(reader, step) {

		// Une sous-étape choisie garde son étape choisie, que `component.css` éteint alors
		// (`util-procedure-sub`), comme dans la maquette.
		const parent = step.closest('.util-procedure-step');

		LearningReader.getNodes(reader).forEach(node => node.classList.toggle('selected', node === step || node === parent));

		const media = step.qs(':scope > .block-step-media');

		const capture = reader.qs('.learning-reader-capture');

		reader.qs('.learning-reader-zoom').hidden = (media === null);
		capture.classList.toggle('learning-reader-capture-stale', media === null);

		if(media === null) {
			return;
		}

		capture.qsa(':scope > .block-step-media', node => node.remove());
		capture.classList.remove('learning-reader-capture-portrait');

		LearningReader.shown.set(reader, media);

		const copy = media.cloneNode(true);

		// La copie n'ouvre pas l'agrandi d'elle-même, le lecteur décide de son geste (`start()`) : elle perd
		// les `data-zoom` de la capture (`BlockTypeUi::getStepMedia()`), que `EditorZoom` (zoom.js) écoute
		// sur toute la page.
		copy.getAttributeNames()
			.filter(name => name === 'data-zoom' || name.startsWith('data-zoom-'))
			.forEach(name => copy.removeAttribute(name));

		const image = copy.qs('img');

		capture.prepend(copy);

		// Les repères de la capture choisie s'éclairent du voile commun à chaque vue. Ceux des captures du
		// texte, qui s'affichent toutes ensemble, gardent leur dessin fixe (`read.css`).
		copy.qsa(':scope > .block-step-mark', mark => MainJuiciness.flash(mark));

		// Une capture plus haute que large garde sa taille, dans la hauteur de l'écran (`learning.css`).
		const orient = () => {
			capture.classList.toggle('learning-reader-capture-portrait', image.naturalHeight > image.naturalWidth);
			image.classList.toggle('learning-reader-portrait', image.naturalHeight > image.naturalWidth);
		};

		if(image.complete) {
			orient();
		} else {
			image.addEventListener('load', orient, {once: true});
		}

	}

	/**
	 * L'étape voisine de la liste qui a une capture, la dernière menant à la première et la première à
	 * la dernière : on avance en cliquant la capture, une étape sans capture n'aurait rien à cliquer pour
	 * repartir. La capture garde le focus du clavier quand elle l'avait, la copie remplaçant l'ancienne.
	 */
	static move(reader, direction) {

		const steps = LearningReader.getViews(reader).filter(node => node.qs(':scope > .block-step-media') !== null);
		const position = steps.findIndex(node => node.classList.contains('selected'));
		const step = steps[(Math.max(0, position) + direction + steps.length) % steps.length];
		const focused = reader.qs('.learning-reader-capture').contains(document.activeElement);

		LearningReader.select(reader, step);
		LearningReader.reveal(step);

		if(focused) {
			reader.qs('.learning-reader-capture > .block-step-media').focus();
		}

	}

	/**
	 * L'étape choisie revient en vue, sans déplacer la page quand elle y est déjà, comme dans la
	 * maquette : à côté de la capture, ou sous elle sur une colonne, la marge de défilement de l'étape
	 * comptant la capture qui colle au-dessus (`learning.css`).
	 */
	static reveal(step) {

		const view = step.closest('.learning-reader').qs('.learning-reader-view');

		if(getComputedStyle(view).position !== 'sticky') {
			return;
		}

		// Une sous-étape vient du socle (`util-procedure-substep`, `component.css`), sans la marge de
		// défilement que la feuille donne à l'étape : elle prend celle de son étape, qui compte la barre et,
		// sur une colonne, la capture.
		if(step.matches('.util-procedure-substep')) {
			step.style.scrollMarginTop = getComputedStyle(step.closest('.util-procedure-step')).scrollMarginTop;
		}

		step.scrollIntoView({block: 'nearest'});

	}

}

/**
 * Le signal de lecture d'une leçon (lot L8c), posé par `LessonUi::getReading()` : toutes les
 * `data-period` secondes, la leçon prolonge sa séance du journal (`ReadingLib::see()`), à deux
 * conditions (porte du plan L8, question 1 a). L'onglet est visible, et le stagiaire a agi sur la
 * page depuis moins de `data-idle` secondes : défilement, clic, touche, ou une vidéo en lecture.
 *
 * Une vidéo est une iframe : ce qui s'y passe n'atteint pas le document, qui ne peut savoir ni si elle
 * joue ni si elle est finie. Dans un texte (`editor-video`), un clic dedans lui donne le focus, et une
 * iframe active compte comme une vidéo regardée. Dans un bloc Vidéo, le clic sur « Lire la vidéo »
 * pose le lecteur (`BlockVideo`) et le focus retombe sur le document : le lecteur s'annonce par
 * `blockVideoPlay`, et la lecture compte tant qu'un cadre lancé est à l'écran, onglet visible.
 *
 * Une vidéo lancée ne tient la lecture que pendant `data-video-limit` secondes, la durée estimée de
 * la leçon : le temps mesuré est remis à un tiers dans le relevé de suivi, et il ne peut pas croitre
 * derrière une vidéo finie ou en pause, que rien ici ne distingue d'une vidéo qui joue. Ce délai
 * court une fois par leçon ouverte, depuis la première vidéo lancée. Ni un geste ni une autre vidéo
 * ne le relancent, sans quoi trois vidéos tripleraient le plafond. Passé le délai, un bloc Vidéo ne
 * tient plus la lecture, ni par son cadre à l'écran ni par le focus de son lecteur, qu'un clic sur
 * pause suffit à lui donner. Ce que le plafond ne vise pas compte comme avant lui : un geste, la
 * vidéo d'un texte qui a le focus, un `<video>` en lecture, dont le document sait s'il joue.
 *
 * Qu'un cadre soit à l'écran se lit dans un état que l'observateur tient à jour, jamais par une
 * mesure dans le battement, qui forcerait une mise en page toutes les `data-period` secondes. Cet
 * état ne survit pas à l'écran qui l'a produit : une navigation ajax garde le document, et un cadre
 * ou un délai resté là ferait compter la leçon suivante sur la vidéo de la précédente. Les cadres
 * ne survivent pas non plus à un nouveau rendu de la même leçon, qui remplace son contenu et son
 * nœud sans navigation : le délai, lui, reste, la leçon n'ayant pas changé.
 *
 * L'intervalle s'arrête dès que son nœud a quitté le document, et non sur un sélecteur : la leçon
 * suivante, atteinte en navigation ajax, pose un nœud de même forme, que l'ancien intervalle
 * prendrait pour le sien et ferait signaler pour la mauvaise leçon. Les écouteurs d'activité, eux,
 * ne se posent qu'une fois pour tout le document.
 *
 * Le signal part sans contexte, comme `FinancialYearDocument.checkGeneration()` : un signal de fond
 * ne verrouille rien et n'a pas d'erreur à afficher.
 */
class LearningReading {

	static activeAt = null;

	static observer = null;
	static framesVisible = new Set();

	// En millisecondes : le plafond de la leçon ouverte, et l'instant où il tombe, sur l'horloge de
	// `performance.now()`. Sans leçon ouverte, pas de plafond ; sans vidéo lancée, pas d'instant.
	static videoLimit = null;
	static videoUntil = null;

	static start(node) {

		LearningReading.listen();
		LearningReading.closeFrames();
		LearningReading.activeAt = performance.now();
		LearningReading.videoLimit = parseInt(node.dataset.videoLimit) * 1000;

		const period = parseInt(node.dataset.period) * 1000;
		const idle = parseInt(node.dataset.idle) * 1000;

		const intervalId = setInterval(() => {

			if(node.isConnected === false) {
				clearInterval(intervalId);
				return;
			}

			if(LearningReading.isVideoOver()) {
				LearningReading.closeFrames();
			}

			if(
				document.visibilityState !== 'visible' ||
				LearningReading.isActive(idle) === false
			) {
				return;
			}

			new Ajax.Query()
				.method('post')
				.url('/learning/reading:doSee')
				.body({
					lesson: node.dataset.lesson
				})
				.fetch();

		}, period);

	}

	static listen() {

		if(LearningReading.activeAt !== null) {
			return;
		}

		const touch = () => LearningReading.activeAt = performance.now();

		// En capture : le défilement d'un bloc intérieur ne remonte pas jusqu'au document.
		document.addEventListener('scroll', touch, {capture: true, passive: true});
		document.addEventListener('pointerdown', touch, {capture: true, passive: true});
		document.addEventListener('keydown', touch, {capture: true, passive: true});

		LearningReading.observer = new IntersectionObserver(entries => entries.forEach(entry => {

			if(entry.isIntersecting) {
				LearningReading.framesVisible.add(entry.target);
			} else {
				LearningReading.framesVisible.delete(entry.target);
			}

		}));

		document.addEventListener('blockVideoPlay', e => LearningReading.watchFrame(e.target));
		document.addEventListener('navigation.sleep', () => LearningReading.forgetFrames());

	}

	static watchFrame(frame) {

		if(LearningReading.videoLimit === null) {
			return;
		}

		const now = performance.now();

		if(LearningReading.videoUntil === null) {
			LearningReading.videoUntil = now + LearningReading.videoLimit;
		}

		if(now < LearningReading.videoUntil) {
			LearningReading.observer.observe(frame);
		}

	}

	static closeFrames() {

		LearningReading.observer.disconnect();
		// Une entrée déjà en file serait livrée après la déconnexion et remettrait un cadre dans la
		// liste qu'on vide : la file se vide avec elle.
		LearningReading.observer.takeRecords();
		LearningReading.framesVisible.clear();

	}

	static forgetFrames() {

		LearningReading.closeFrames();

		LearningReading.videoLimit = null;
		LearningReading.videoUntil = null;

	}

	static isVideoOver() {
		return (LearningReading.videoUntil !== null && performance.now() >= LearningReading.videoUntil);
	}

	static isActive(idle) {

		if(performance.now() - LearningReading.activeAt < idle) {
			return true;
		}

		if(LearningReading.framesVisible.size > 0) {
			return true;
		}

		const focused = document.activeElement;

		// Le lecteur d'un bloc Vidéo se reconnait à la parenté que `BlockVideo` écrit, et son focus
		// tombe avec le plafond de ce bloc. Toute autre iframe est la vidéo d'un texte, hors plafond.
		if(
			focused !== null &&
			focused.tagName === 'IFRAME' &&
			(
				focused.matches('.block-video-frame > iframe') === false ||
				LearningReading.isVideoOver() === false
			)
		) {
			return true;
		}

		return Array.from(document.querySelectorAll('video'))
			.some(video => video.paused === false && video.ended === false);

	}

}

/**
 * La liste du sommaire dans l'éditeur d'une leçon (`learning-summary`) : les titres des Sections de
 * premier niveau qui le suivent, recopiés de leurs têtes. Un geste ne renvoie que le bloc qu'il touche,
 * sans la leçon : la page ne peut donc pas la préparer. À la lecture, le serveur la rend
 * (`LessonLib::fillReader()`).
 */
class LearningSummary {

	static fill(list) {

		const envelope = list.closest('[data-block]');

		if(envelope === null) {
			return;
		}

		list.innerHTML = '';

		for(let node = envelope.nextElementSibling; node !== null; node = node.nextElementSibling) {

			if(node.matches('[data-block-section]') === false) {
				continue;
			}

			const title = node.qs('.block-section-head .util-title h2');

			if(title === null) {
				continue;
			}

			const item = document.createElement('li');
			item.className = 'learning-summary-item';
			item.textContent = title.textContent;
			list.append(item);

		}

	}

}

/**
 * La bulle des barres de l'accueil d'un réseau, dans la coque `util-tip` du socle, à la souris
 * seulement, comme celle des prévisions (forecast.js) : le doigt lit les mêmes nombres sur la ligne
 * du jour. Une part de jauge dit sa phrase en tête ; une barre du graphique dit sa formation et son
 * jour en tête, puis ses inscrits et ses places, dont les libellés sont posés sur le graphique. Tout
 * s'écrit en texte, jamais en HTML.
 */
class LearningDatesTip {

	static tip = null;

	static get(target) {
		return (target instanceof Element) ? target.closest('[data-dates-tip]') : null;
	}

	static show(node) {

		if(this.tip === null) {
			document.body.insertAdjacentHTML('beforeend', '<div class="util-tip util-tip-above"></div>');
			this.tip = document.body.lastElementChild;
		}

		this.tip.innerHTML = '<div class="util-tip-head"><b></b><span></span></div>';
		this.tip.qs('.util-tip-head > b').textContent = node.dataset.datesTip;

		if(node.dataset.datesTipDay !== undefined) {

			const chart = node.parentElement;
			const values = node.dataset.datesTipValues.split(' ');
			const labels = [chart.dataset.datesTipTaken, chart.dataset.datesTipSeats];

			this.tip.qs('.util-tip-head > span').textContent = node.dataset.datesTipDay;
			this.tip.insertAdjacentHTML('beforeend', '<div class="util-tip-figures"><div><div class="util-tip-label"></div><div class="util-tip-value"></div></div><div><div class="util-tip-label"></div><div class="util-tip-value"></div></div></div>');

			this.tip.qsa('.util-tip-label').forEach((label, position) => label.textContent = labels[position]);
			this.tip.qsa('.util-tip-value').forEach((value, position) => value.textContent = values[position]);

		}

		this.tip.classList.add('util-tip-open');

		// Au-dessus du repère, la flèche sur son milieu, la bulle tenue dans la fenêtre
		const box = node.getBoundingClientRect();
		const x = box.left + box.width / 2;
		const left = Math.max(8, Math.min(x - 24, document.documentElement.clientWidth - this.tip.offsetWidth - 8));

		this.tip.style.left = left +'px';
		this.tip.style.top = (box.top - this.tip.offsetHeight - 8) +'px';
		this.tip.style.setProperty('--tip-arrow', (x - left - 5) +'px');

	}

	static hide() {
		this.tip?.classList.remove('util-tip-open');
	}

}

document.addEventListener('pointerover', (e) => {

	const node = LearningDatesTip.get(e.target);

	if(node !== null && e.pointerType !== 'touch') {
		LearningDatesTip.show(node);
	}

});

document.addEventListener('pointerout', (e) => {

	if(LearningDatesTip.get(e.target) !== null) {
		LearningDatesTip.hide();
	}

});

// Une barre mène à ses inscrits : la page suivante ne doit pas garder la bulle
document.addEventListener('pointerdown', () => LearningDatesTip.hide());
