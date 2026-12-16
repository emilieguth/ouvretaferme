<?php
namespace cash;

class DevObserverUi {

	public static function apiLabels(): array {

		return [
			'cash' => [
				'title' => s('Cahiers de caisse'),
				'description' => s("Vos cahiers de caisse, chacun rattaché à un mode de règlement, et la suite d'écritures qui les composent.")
			],
			'cash\Register' => [
				'title' => s('Cahier'),
				'plural' => s('cahiers de caisse'),
				'singular' => s('cahier de caisse'),
				'gender' => 'm',
				'description' => s('Les cahiers de caisse de votre structure, chacun rattaché à un mode de règlement.')
			],
			'cash\Cash' => [
				'title' => s('Opérations de caisse'),
				'plural' => s('écritures de caisse'),
				'singular' => s('écriture de caisse'),
				'gender' => 'f',
				'description' => s('Les écritures d\'un cahier de caisse. Une écriture ne se crée pas par l\'API : elle prend sa place dans la suite du cahier et vient le plus souvent d\'une vente, d\'un rapprochement bancaire ou d\'une transaction Stripe. Le statut du justificatif (proofStatus) n\'est rendu qu\'aux structures qui ont accès aux justificatifs.')
			]
		];

	}

	/** L'exemple d'un numéro de compte est un compte que la validation du cahier accepte, et non un texte quelconque. */
	public static function apiFields(): array {

		return [
			'cash\Cash' => [
				'vatAutoLiquidation' => ['type' => 'boolean', 'description' => s("Vrai pour un bien acheté dans un autre pays de l'Union européenne et ramené en France, quand le vendeur a facturé sans TVA en indiquant que l'acheteur la déclare. La structure doit alors la TVA du bien et la déduit. Le champ vat porte cette TVA, au taux vatRate, et amountIncludingVat vaut amountExcludingVat. L'API ne modifie pas ce champ, et refuse sur une telle écriture des montants qui ne suivent pas cette règle.")],
			],
			'cash\Register' => [
				'accountNumber' => ['type' => 'string', 'nullable' => TRUE, 'example' => \account\AccountSetting::CASH_SUB_ACCOUNT_CLASS, 'description' => s("Numéro du compte de la caisse, dans l'une des classes {value}. Le cahier l'exige quand hasAccounts est vrai et le remet à vide sinon.", join(', ', CashSetting::CLASSES))],
				'bankAccountNumber' => ['type' => 'string', 'nullable' => TRUE, 'example' => \account\AccountSetting::BANK_ACCOUNT_CLASS, 'description' => s("Numéro de compte par défaut des dépôts et retraits bancaires, dans l'une des classes {value}. Vous pouvez l'omettre à la création, et le cahier l'exige à la mise à jour quand hasAccounts est vrai.", join(', ', CashSetting::BANK_CLASSES))],
			]
		];

	}

}
?>
