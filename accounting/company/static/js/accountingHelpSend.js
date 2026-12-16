/**
 * Le panneau d'envoi des messages de l'équipe (`AccountingHelpUi::send()`).
 *
 * Le panneau porte l'e-mail tel qu'il partira pour chacun des trois états : changer d'état ne fait
 * que montrer le bon. Il n'y a donc rien à redemander au serveur, et l'e-mail montré est exactement
 * celui que `notifyStructure()` enverra.
 */
class CompanyAccountingHelpSend {

	// L'écouteur est posé sur le groupe de boutons radio, que l'événement traverse en remontant.
	static changeStatus(group) {

		const status = group.qs('input:checked').value;
		const form = group.firstParent('form');

		form.qsa('[data-mail]', node => node.classList.toggle('hide', node.dataset.mail !== status));

		this.fit(form.qs('[data-mail="'+ status +'"] iframe'));

	}

	// Un e-mail masqué n'a pas de hauteur : il se recale quand il devient visible.
	static fit(iframe) {
		iframe.style.height = (iframe.contentDocument.documentElement.scrollHeight + iframe.offsetHeight - iframe.clientHeight) +'px';
	}

}
