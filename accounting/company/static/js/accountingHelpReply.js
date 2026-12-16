/**
 * Le formulaire de message posé sous le fil d'une demande, côté structure comme côté équipe. Le bouton
 * du fil l'ouvre et place le curseur dans le message ; un second clic le referme.
 */
class CompanyAccountingHelpReply {

	static toggle() {

		const reply = qs('#accounting-help-reply');

		if(reply.toggle() === 'removeHide') {
			this.focus(reply);
		}

	}

	// autofocus n'est lu qu'au chargement complet d'une page, pas sur un contenu posé par la navigation ajax.
	static focus(reply) {

		reply.qs('textarea').focus();

	}

}
