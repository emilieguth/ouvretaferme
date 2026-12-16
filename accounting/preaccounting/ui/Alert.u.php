<?php
namespace preaccounting;

class AlertUi {

	public static function getError(string $fqn): mixed {

		// Ces refus parlent de l'année que l'écran affiche : la tenue se lit sur l'année que
		// StructureLib::load() pose sur la structure connectée.
		return match($fqn) {

			'Import::overpaidAllocationChanged' => s("Le choix du trop-perçu vient de changer sur la pièce de ce règlement, et rien n'a été importé. Relancez l'import."),
			'Import::importNotBelongsToFinancialYear' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("Les dates des paiements ne correspondent pas à l'année.") :
				s("Les dates des paiements ne correspondent pas à l'exercice comptable."),
			'Import::importUnknownType' => s("Ce type d'import n'existe pas."),
			'Import::importNoFinancialYear' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("Il n'y a pas d'année dans laquelle importer les paiements.") :
				s("Il n'y a pas d'exercice comptable dans lequel importer les paiements."),
			'Import::importCannotWriteInFinancialYear' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("Il n'est plus possible de créer des écritures dans cette année.") :
				s("Il n'est plus possible de créer des écritures dans cet exercice comptable."),

			'Purchase::proposalGone' => s("Ce compte n'est plus proposé pour cet article : rechargez la page pour voir la proposition à jour."),
			'Purchase::rowGone' => s("Cet article a déjà reçu un compte : rechargez la page pour voir la liste à jour."),
			'Purchase::setChanged' => s("Ce groupe a changé depuis l'affichage, rechargez la page pour voir la liste à jour."),
			'Purchase::goodsChanged' => s("Les biens de cette facture ont changé depuis l'affichage, rechargez la page pour voir la liste à jour."),
			'Sale::rowGone' => s("Cet article a déjà reçu un compte : rechargez la page pour voir la liste à jour."),
			'Sale::accountNumber.empty' => s("Choisissez un numéro de compte."),
			'Sale::accountNumber.class' => s("Ce numéro de compte ne convient pas à un article vendu. Les classes possibles sont : {value}.", implode(', ', \preaccounting\SaleAccountLib::getAccountClasses())),

			'Suggestion::paymentMethod.check', 'Suggestion::paymentMethod.owned' => s("Ce mode de règlement n'existe plus."),
			'Suggestion::paymentMethod.purchase' => s("Choisissez un mode de règlement fourni par défaut."),
			'Suggestion::paymentMethod.sale' => s("Choisissez un mode de règlement dont l'argent arrive sur le compte bancaire."),
			'Suggestion::paymentMethod.online' => s("Rapprochez un versement Stripe depuis le cahier de caisse Stripe, pas depuis une vente ou une facture."),
			'Suggestion::suggestions.check' => s("Les documents cochés ont déjà été rapprochés ou ignorés, rechargez la page pour voir la liste à jour."),

			default => null

		};

	}

	public static function getSuccess(string $fqn): ?string {

		return match($fqn) {

			'Reconciliation::reconciliate' => s("Le rapprochement sélectionné a bien été réalisé."),
			'Reconciliation::reconciliateSeveral' => s("Les rapprochements sélectionnés ont bien été réalisés."),
			'Reconciliation::ignored' => s("Le rapprochement sélectionné a bien été ignoré."),
			'Reconciliation::ignoredSeveral' => s("Les rapprochements sélectionnés ont bien été ignorés."),
			'Reconciliation::cancelled' => s("Le rapprochement sélectionné a bien été annulé."),

			'Suggestion::paymentMethod.updated' => s("Le mode de règlement a bien été enregistré."),
			'Suggestion::recalculated' => s("Les suggestions de rapprochement bancaire ont bien été recalculées."),

			'Payment::ignored' => s("Ce paiement a bien été ignoré et ne sera ni proposé à l'import à l'avenir, ni importé."),
			'Payment::accountingIgnored' => s("Ce règlement a été ignoré : il ne vous sera plus proposé."),
			'Payment::accountingIgnoredAll' => s("Ces règlements ont été ignorés : ils ne vous seront plus proposés."),
			'Sale::accountingIgnored' => s("Cette vente a été ignorée : elle ne vous sera plus proposée."),
			'Customer::accountingIgnored' => s("Ce client a été ignoré : ni ses ventes ni ses règlements ne vous seront plus proposés."),

			'Line::accountsAccepted' => s("Les comptes proposés ont bien été affectés."),
			'Line::accountUpdated' => s("Le numéro de compte a bien été enregistré."),
			'Sale::accountUpdated' => s("Le numéro de compte a bien été enregistré."),
			'Sale::accountRemoved' => s("Le numéro de compte a bien été retiré. Cet article ne pourra pas être importé en comptabilité tant qu'il n'en aura pas."),

			'Preaccounting::imported' => s("L'import a bien été réalisé."),
			'Preaccounting::importedWithIgnored' => s("L'import a bien été réalisé. Attention, toutes les opérations n'ont pas été importées. Corrigez les points listés sur la page d'import pour le finaliser."),

			default => null

		};


	}

}
?>
