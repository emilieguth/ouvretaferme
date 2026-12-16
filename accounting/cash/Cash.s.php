<?php
namespace cash;

class CashSetting extends \Settings {

	const CLASSES = ['53', '511', '517'];

	// Un versement parti sur un compte que la comptabilité ne tient pas (compte SumUp Business) transite par les virements internes
	const BANK_CLASSES = [\account\AccountSetting::BANK_ACCOUNT_CLASS, \account\AccountSetting::FINANCIAL_INTERNAL_TRANSFER_CLASS];
	const DRAFT_LIMIT = 300;
	const DELETE_LIMIT = 10;

	const AMOUNT_THRESHOLD = 76;

	// Délai avant de proposer une actualisation manuelle des transactions Stripe
	const STRIPE_REFRESH_DELAY = '2 hours';

	// Âge au-delà duquel une transaction en attente n'est plus repêchée automatiquement
	const PARTNER_RECONCILIATION_DELAY = '6 months';

	// Un versement se cherche en banque à ce nombre de jours de sa date, de part et d'autre : la banque met
	// quelques jours à le publier. Tant qu'il n'est pas plus vieux, la file le dit en attente sans rien demander
	const PAYOUT_BANK_DAYS = 5;

	// Sans import réussi depuis cette durée, un cahier relié ne retient plus les règlements carte : sa connexion est perdue
	const PARTNER_IMPORT_STALE_DELAY = '7 days';

	// Le plus petit écart qui existe entre le cahier et le compte du partenaire : `getPartnerGap()` arrondit
	// au centime, et ce qui reste en deçà n'est que le résidu d'une somme de flottants
	const STRIPE_GAP_TOLERANCE = 0.01;

	// Les types du grand livre Stripe que l'import lit déjà par leur propre liste, et qui ne doivent pas l'être deux fois
	const STRIPE_LEDGER_TYPES_READ = [
		'charge', // StripeLib::getCharges()
		'payment', // StripeLib::getCharges(), qui liste aussi les paiements reçus d'une charge de destination
		'refund', // StripeLib::getRefunds()
		'payment_refund', // StripeLib::getRefunds(), pour ces mêmes paiements
		'payout', // StripeLib::getPayouts()
	];

	// Lus par StripeLib::getTransfers(), sur le seul compte de la plateforme : ailleurs, ils restent à classer
	const STRIPE_LEDGER_TYPES_TRANSFER = ['transfer', 'transfer_refund'];

	// Au-delà de ce nombre de lignes en défaut, la file d'un cahier relié propose de repartir au propre
	const REPRISE_LINES_MIN = 20;

	// En deçà de ce nombre de lignes, une pile du résumé se déplie d'office
	const SUMMARY_OPEN_LIMIT = 5;

	// Un virement émis depuis un compte SumUp Business porte lui aussi « SumUp » dans son libellé : seuls ces motifs signent un versement
	const PAYOUT_SCHEMES = [
		\payment\MethodLib::SUMUP_CARD => ['%sumup limited%', '%sumup pid%', '%payout%'],
	];

	// SumUp date une retenue du jour du remboursement, qui précède le versement qui la porte : sa lecture remonte avant la reprise
	const SUMUP_PAYOUT_LOOKBACK = '12 months';

	// Rapprochement automatique d'une transaction SumUp ou Stripe avec une vente de caisse dont le montant diffère : écart
	// de montant admis en euros, écart d'heure admis et avance minimale du plus proche sur le suivant, en secondes
	const PARTNER_RECONCILIATION_GAP_MAX = 0.10;
	const PARTNER_RECONCILIATION_TIME_MAX = 300;
	const PARTNER_RECONCILIATION_TIME_MARGIN = 60;

	// Au rapprochement manuel d'une transaction SumUp ou Stripe, écart en euros au-delà duquel une vente de caisse du jour n'est plus proposée
	const PARTNER_MANUAL_GAP_MAX = 1.00;

	// Les données personnelles retirées des réponses gardées dans `Import.raw`, par clé de premier niveau de chaque objet :
	// une clé homonyme dans un sous-objet (`balance_transaction` dépliée) est une autre donnée. Sans en-tête `Stripe-Version`,
	// chaque compte répond dans sa propre version d'API : `source` et `refunds` en font partie sur certaines
	const RAW_PERSONAL_STRIPE_CHARGE = ['billing_details', 'receipt_email', 'receipt_number', 'receipt_url', 'shipping', 'customer', 'payment_method', 'fraud_details', 'outcome', 'failure_message', 'radar_options', 'source', 'refunds'];
	const RAW_PERSONAL_STRIPE_REFUND = ['destination_details', 'instructions_email', 'receipt_number', 'customer', 'customer_account', 'payment_method'];
	const RAW_PERSONAL_STRIPE_PAYOUT = ['destination', 'trace_id'];
	const RAW_PERSONAL_SUMUP_TRANSACTION = ['user'];

	// Octets d'un MEDIUMTEXT : un brut plus long ferait échouer l'écriture de l'import, rejoué ensuite sur la même fenêtre
	const RAW_MAX_LENGTH = 16777215;

	// Les détails du moyen de paiement portent la carte du payeur sous une clé nommée d'après son type
	const RAW_STRIPE_CHARGE_DETAILS_KEPT = ['type'];

	// Ce que l'import lit de la source d'un mouvement du grand livre : celle d'un litige porte aussi ses preuves, nom et adresse du client compris
	const STRIPE_LEDGER_SOURCE_KEPT = ['id', 'object', 'charge', 'payment_intent', 'status'];

	public static function getThirdPartyName(string $partner): string {

		return match($partner) {
			Transaction::STRIPE => 'Stripe',
			Transaction::SUMUP => 'SumUp',
		};

	}

	public static function getCommissionAccountClass(bool $isCashReceipts): int {

		return $isCashReceipts ?
			\account\AccountSetting::CHARGE_BUY_ACCOUNT_CLASS :
			\account\AccountSetting::CHARGE_COMMISSION_ACCOUNT_CLASS;

	}

	public static function getFeeAccountClass(bool $isCashReceipts): int {

		return $isCashReceipts ?
			\account\AccountSetting::CHARGE_BUY_ACCOUNT_CLASS :
			\account\AccountSetting::CHARGE_BANK_ACCOUNT_CLASS;

	}

	const TODO_PAGE = 20;

	const SOURCE_ACCOUNTS = [Cash::BANK_MANUAL, Cash::BUY_MANUAL, Cash::SELL_MANUAL, Cash::OTHER];
	const SOURCE_PRIVATE_ACCOUNTS = [Cash::PRIVATE];

	// Au plan des associations, l'apport d'un membre entre dans les fonds propres, sans droit de reprise s'il est
	// définitif, avec droit de reprise s'il est conditionnel (ANC 2018-06, art. 131-2), et la structure choisit selon
	// la convention d'apport
	const ASSOCIATION_PRIVATE_CLASSES = ['102', '103'];

	// Les formes juridiques de la liste (`StructureSetting::CATEGORIES_JURIDIQUES`) que le droit range parmi les sociétés,
	// dont un associé apporte au 455 : la société créée de fait et la société en participation (Code civil, art. 1871 et
	// 1873), les SARL, SA et SAS, le GAEC, la SCEA, l'EARL et les coopératives agricoles. Le cahier de caisse
	// (`Cash::getPrivateAccount()`) et la dépense payée de sa poche (`\proof\WithoutProofLib::getKind()`) la lisent. Une
	// forme ajoutée à la liste n'y entre que par décision
	const SOCIETY_LEGAL_CATEGORIES = [
		2200, \structure\StructureSetting::CATEGORIE_JURIDIQUE_SOCIETE_EN_PARTICIPATION,
		\structure\StructureSetting::CATEGORIE_JURIDIQUE_SARL, 5500, 5710,
		\structure\StructureSetting::CATEGORIE_GAEC, 6597, \structure\StructureSetting::CATEGORIE_EARL, 6317, 6318,
	];

	// Les saisies qui ont quelqu'un en face : le fournisseur d'un achat, le client d'une vente, le tiers d'une autre opération
	const SOURCE_THIRD_PARTY = [Cash::BUY_MANUAL, Cash::SELL_MANUAL, Cash::OTHER];

	// Au livre des recettes, une recette « Autre » se range par sa nature : une recette de l'activité ou la
	// vente d'une immobilisation. En chaînes, comme le numéro posté et le numéro en base, ce que
	// `AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS`, un entier, n'est pas
	const CASH_RECEIPTS_ACTIVITY_CLASS = '70';
	const CASH_RECEIPTS_ASSET_SALE_CLASS = \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS;
	const CASH_RECEIPTS_OTHER_CREDIT_CLASSES = [self::CASH_RECEIPTS_ACTIVITY_CLASS, self::CASH_RECEIPTS_ASSET_SALE_CLASS];

	// À la sortie, une dépense de l'activité, ou l'achat d'une immobilisation sur son compte de classe 2
	// (`AccountSetting::ASSET_PURCHASE_CLASSES`) : la nature cochée voyage seule, le numéro se lit ensuite
	const CASH_RECEIPTS_EXPENSE_CLASS = '60';
	const CASH_RECEIPTS_NATURE_EXPENSE = 'expense';
	const CASH_RECEIPTS_NATURE_ASSET = 'asset';

	// Les familles d'opération que la recherche d'un cahier propose, et les origines que chacune
	// regroupe : une vente se cherche d'un seul geste, qu'elle ait été saisie ou importée
	const SEARCH_SOURCES = [
		'sell' => [Cash::SELL_MANUAL, Cash::SELL_SALE, Cash::SELL_INVOICE],
		'buy' => [Cash::BUY_MANUAL],
		'bank' => [Cash::BANK_MANUAL, Cash::BANK_CASHFLOW],
		'private' => [Cash::PRIVATE],
		'wallet' => [Cash::WALLET],
		'balance' => [Cash::BALANCE],
		'initialCorrection' => [Cash::INITIAL_CORRECTION],
		'other' => [Cash::OTHER],
	];

	// Les ventes que le cahier accepte d'écrire : un brouillon, un panier ou une vente expirée n'a
	// encore rien constaté. La liste sert aussi à ce qui est proposé au rapprochement, sans quoi
	// l'utilisateur rapprocherait une vente dont l'écriture serait ensuite refusée, sans rien lui dire.
	const SALE_STATUSES = [\selling\Sale::CONFIRMED, \selling\Sale::PREPARED, \selling\Sale::DELIVERED];

	// Sur un cahier relié, une vente annulée reste à écrire : l'argent a bel et bien été encaissé,
	// et c'est un remboursement, pas l'annulation, qui le fera ressortir du cahier
	const SALE_STATUSES_PARTNER = [...self::SALE_STATUSES, \selling\Sale::CANCELED];

	const RECONCILIATIONS_CANCELABLE = [Transaction::TIME, Transaction::CARD, Transaction::SUM, Transaction::GROUP];

	const RECONCILIATE_PROPOSED_MIN = 2;

	// En dessous, les gestes de chaque ligne suffisent : « Tout importer » et « Tout ignorer » n'apparaissent qu'à partir de ce nombre de lignes
	const SUGGESTIONS_MASS_MIN = 3;

	const PARTNER_DELAY_RECONCILIATION = 6; // Fenêtre pour chercher les correspondances à rapprocher (en mois)

	// Le solde initial et ses corrections disent ce que la caisse contenait au départ du cahier, aucune recette ni
	// dépense : ils ne passent jamais en comptabilité, et rien ne les attend à l'import ni au justificatif
	const SOURCES_OUTSIDE_ACCOUNTING = [Cash::INITIAL, Cash::INITIAL_CORRECTION];

	// Au-delà, le cahier n'accepte plus de correction du solde initial (décidé le 2026-11-25)
	const INITIAL_CORRECTIONS_MAX = 2;

}
?>
