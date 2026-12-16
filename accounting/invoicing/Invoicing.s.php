<?php
namespace invoicing;

class InvoicingSetting extends \Settings {

	const INVOICES_PER_PAGE = 100;

	// La mise en production des périodes d'abonnement en BG-14 et BG-26 : une facture éditée avant, dont le PDF
	// ne dit pas la période, a été émise avec le jour de la vente (selling\InvoicingLib::isIssuedWithSalePeriods())
	const SALE_PERIODS_SINCE = '2026-11-30 17:37:00';
	const ADMIN_LOGS_PER_PAGE = 200;

	const SIREN_IDENTIFIER = '0002';
	const SIRET_IDENTIFIER = '0009';

	const FR_SCHEME_ID = '0225';
	const FR_PUBLIC_SCHEME_ID = '0224';
	const BE_VAT_SCHEME_ID = '9925';
	const BE_SCHEME_ID = '0208';

	const FR_PUBLIC_SUFFIX = '_FACTURES_PUBLIQUES';

	// Nature du flux au sens de la réforme (processing_rule). La PA la calcule elle-même ; on la lui
	// transmet pour qu'elle refuse l'envoi quand son calcul contredit le nôtre.
	const PROCESSING_RULE_B2B = 'B2B';
	const PROCESSING_RULE_B2C = 'B2C';
	const PROCESSING_RULE_B2B_INT = 'B2BInt';
	const PROCESSING_RULE_B2G = 'B2G';

	/**
	 * Les natures de flux qui portent un cycle de vie, et sont donc les seules à accepter autre chose
	 * qu'un encaissement.
	 *
	 * XP Z12-012 BR-FR-CDV-CL-01 : « seuls les flux régulés (e-invoicing) font l'objet de CDV vers le
	 * PPF ». Les autres relèvent de l'e-reporting, où la plateforme ne retient que le fr:212, qui
	 * porte l'information fiscale, la TVA étant exigible à l'encaissement.
	 *
	 * Liste des flux admis et non des flux exclus : la plateforme en ajoute (neuf valeurs au
	 * 06/09/2026), et une nature inconnue de nous ne doit pas être présumée régulée.
	 */
	const PROCESSING_RULES_WITH_LIFECYCLE = [
		self::PROCESSING_RULE_B2B,
		self::PROCESSING_RULE_B2G,
	];

	// Moyens de paiement (BT-81, codelist UNTDID 4461) traduits en modes de règlement du produit.
	// Les codes sans équivalent, dont « 1 » (instrument non défini), « 57 » et « 97 », sont absents à
	// dessein : la facture est alors réglée sans que l'on sache comment, et il n'y a rien à écrire.
	// La table sert aussi à l'émission (UblBuilderLib::getPaymentMeansCode()), où le premier code d'un mode
	// est celui qui part : son ordre fait partie du contrat. À la réception, la table se lit par
	// Invoicing::getPaymentMeansMethod(), où le paiement en ligne (68) devient une carte bancaire.
	const PAYMENT_MEANS_METHODS = [
		'10' => \payment\MethodLib::CASH,
		'20' => \payment\MethodLib::CHECK,
		'30' => \payment\MethodLib::TRANSFER,
		'42' => \payment\MethodLib::TRANSFER,
		'48' => \payment\MethodLib::CARD,
		'49' => \payment\MethodLib::DIRECT_DEBIT,
		'58' => \payment\MethodLib::TRANSFER,
		'59' => \payment\MethodLib::DIRECT_DEBIT,
		'60' => \payment\MethodLib::BILL_EXCHANGE,
		'68' => \payment\MethodLib::ONLINE_CARD,
		'70' => \payment\MethodLib::BILL_EXCHANGE,
	];

	// Code d'exigibilité de la TVA (BT-8) : la même date se code différemment en UBL (UNTDID 2005) et
	// en CII (UNTDID 2475), et la plateforme rend l'un ou l'autre selon le format reçu.
	const VAT_DUE_DATE_UBL_INVOICE_ISSUE = '3';
	const VAT_DUE_DATE_UBL_DELIVERY = '35';
	const VAT_DUE_DATE_UBL_PAID = '432';
	const VAT_DUE_DATE_CII_INVOICE_ISSUE = '5';
	const VAT_DUE_DATE_CII_DELIVERY = '29';
	const VAT_DUE_DATE_CII_PAID = '72';

	const VAT_DUE_DATE_CODES_PAYMENT = [self::VAT_DUE_DATE_UBL_PAID, self::VAT_DUE_DATE_CII_PAID];
	const VAT_DUE_DATE_CODES_DEBIT = [
		self::VAT_DUE_DATE_UBL_INVOICE_ISSUE, self::VAT_DUE_DATE_CII_INVOICE_ISSUE,
		self::VAT_DUE_DATE_UBL_DELIVERY, self::VAT_DUE_DATE_CII_DELIVERY,
	];

	const PROCESSUS_TYPES = [ // BT-23
		'B1', // Dépôt d'une facture de bien
		'S1', // Dépôt d'une facture de prestation de services
		'M1', // Dépôt d'une facture double (livraison de biens et services qui ne sont pas accessoires l'une de l'autre)
		'B2', // Dépôt d'une facture de bien déjà payée
		'S2', // Dépôt d'une facture de prestation de services déjà payée
		'M2', // Dépôt d'une facture double déjà payée
		'S3', // Dépôt d'une demande de paiement de sous-traitance avec paiement direct (uniquement B2G, non vérifiable)

		'B4', // Dépôt d'une facture définitive (après acompte) de bien
		'S4', // Dépôt d'une facture définitive (après acompte) de prestation de services
		'M4', // Dépôt d'une facture définitive (après acompte) double
		'S5', // Dépôt par un sous-traitant d'une facture de prestation de services
		'S6', // Dépôt par un cotraitant d'une facture de prestation de services
		'B7', // Dépôt d'une facture de bien ayant fait l'objet d'un e-reporting (TVA déjà collectée)
		'S7', // Dépôt d'une facture de prestation de service ayant fait l'objet d'un e-reporting (TVA déjà collectée)
		'B8', // Dépôt d'une facture multi-vendeurs de bien
		'S8', // Dépôt d'une facture multi-vendeurs de prestation de service
		'M8', // Dépôt d'une facture multi-vendeurs double, contenant des factures qui ne sont pas toutes Sx ou Bx
	];
	// Attention, si B4, S4, M4 alors type_code ne peut pas être 386, 500, 503

	const TYPE_CODES = [ // BT-3
		380, // Facture commerciale
		389, // Facture auto facturée
		393, // Facture affacturée
		386, // Facture d'acompte
		500, // Facture d'acompte auto facturée
		501, // Facture affacturée auto facturée
		384, // Facture rectificative
		471, // Facture rectificative auto facturée
		472, // Facture rectificative affacturée
		473, // Facture rectificative auto facturée affacturée
		261, // Avoir auto facturé
		262, // Avoir pour remise globale
		381, // Avoir
		396, // Avoir affacturé
		502, // Avoir auto facturé affacturé
		503, // Avoir de facture d'acompte
	];


	// La norme réserve ces codes à l'avoir et interdit les totaux négatifs sur une facture, mais un
	// émetteur qui l'ignore envoie un avoir en 380 avec des totaux négatifs (SGT26027100013796, reçue
	// le 15/09/2026) : pour le sens de l'argent, c'est Invoicing::isIncomingFlow() qui tranche, et il
	// lit le type et le signe.
	const CREDIT_NOTE_TYPE_CODES = [261, 262, 381, 396, 502, 503];

	// Factures d'acompte, dont l'auto-facturée. 503 (avoir de facture d'acompte) n'en est pas une :
	// il annule un acompte au lieu d'en appeler un, et n'a pas de facture finale à rejoindre.
	// L'API rend `type_code` en entier : le comparer à une chaîne ne matche jamais.
	const DEPOSIT_TYPE_CODES = [386, 500];


	// Point d'attention : une facture auto-facturée (BT-3 self-billed) inverse la direction :
	// si j'ai auto facturé => la facture est OUT alors que je suis le client
	// si mon client a auto facturé => la facture est IN alors que je suis le fournisseur
	const SELF_BILLED_TYPE_CODES = [389, 500, 501, 471, 473, 261, 502];

	/* Codes montant MDT-207 */

	const AMOUNT_PAID = 'MPA';
	const AMOUNT_CASHED = 'MEN';
	const AMOUNT_CASH_DISCOUNT_ALLOWED = 'ESC'; // Escompte accordé
	const AMOUNT_TO_PAY = 'RAP'; // Reste à payer
	const AMOUNT_ALLOWANCE_GRANTED = 'RAB'; // Rabais accordé
	const AMOUNT_TRADE_DISCOUNT_GRANTED = 'REM'; // Remise accordée
	const AMOUNT_APPROVED_INCLUDING_VAT = 'MAPTTC'; // Montant TTC approuvé
	const AMOUNT_NOT_APPROVED_INCLUDING_VAT = 'MNATTC'; // Montant TTC non approuvé

	/* E_INVOICING */
	const STATUS_SENT = 'fr:200';
	const STATUS_SENT_BY_PLATFORM = 'fr:201';
	const STATUS_RECEIVED = 'fr:202';
	const STATUS_AVAILABLE = 'fr:203';
	const STATUS_SUPPORTED = 'fr:204';
	const STATUS_APPROVED = 'fr:205';
	const STATUS_APPROVED_PARTIALLY = 'fr:206';
	const STATUS_DISPUTE = 'fr:207';
	const STATUS_SUSPENDED = 'fr:208';
	const STATUS_COMPLETED = 'fr:209';
	const STATUS_REFUSED = 'fr:210';
	const STATUS_PAYMENT_SENT = 'fr:211';
	const STATUS_CASHED = 'fr:212';
	const STATUS_REJECTED_BY_PLATFORM = 'fr:213';
	const STATUS_REVIEWED = 'fr:214';
	const STATUS_CANCELED = 'fr:220';
	const STATUS_ERROR = 'fr:221';
	const STATUS_ASK_FOR_DIRECT_PAYMENT = 'fr:224';
	const STATUS_FACTORED = 'fr:225';
	const STATUS_FACTORED_CONFIDENTIAL = 'fr:226';
	const STATUS_CHANGE_PAYMENT_ACCOUNT = 'fr:227';
	const STATUS_NOT_FACTORED = 'fr:228';
	const STATUS_INADMISSIBLE = 'fr:501';
	const STATUS_API_UPLOADED = 'api:uploaded';
	const STATUS_API_VALIDATED = 'api:validated';
	const STATUS_API_RECEIVED = 'api:received';
	const STATUS_API_SENT = 'api:sent';
	const STATUS_API_REJECTED = 'api:rejected';
	const STATUS_API_ACCEPTED = 'api:accepted';
	const STATUS_API_INVALID = 'api:invalid';

	const ALL_STATUSES = [
		self::STATUS_SENT, self::STATUS_SENT_BY_PLATFORM, self::STATUS_RECEIVED, self::STATUS_AVAILABLE,
		self::STATUS_SUPPORTED, self::STATUS_APPROVED, self::STATUS_APPROVED_PARTIALLY, self::STATUS_DISPUTE,
		self::STATUS_SUSPENDED, self::STATUS_COMPLETED, self::STATUS_REFUSED, self::STATUS_PAYMENT_SENT,
		self::STATUS_CASHED, self::STATUS_REJECTED_BY_PLATFORM, self::STATUS_REVIEWED,
		self::STATUS_CANCELED, self::STATUS_ERROR, self::STATUS_ASK_FOR_DIRECT_PAYMENT, self::STATUS_FACTORED,
		self::STATUS_FACTORED_CONFIDENTIAL, self::STATUS_CHANGE_PAYMENT_ACCOUNT, self::STATUS_NOT_FACTORED,
		self::STATUS_INADMISSIBLE, self::STATUS_API_UPLOADED, self::STATUS_API_VALIDATED, self::STATUS_API_RECEIVED,
		self::STATUS_API_SENT, self::STATUS_API_REJECTED, self::STATUS_API_ACCEPTED, self::STATUS_API_INVALID,
	];

	const FACULTATIVE_STATUSES = [
		self::STATUS_SENT_BY_PLATFORM, self::STATUS_AVAILABLE,
		self::STATUS_SUPPORTED, self::STATUS_APPROVED, self::STATUS_APPROVED_PARTIALLY, self::STATUS_DISPUTE,
		self::STATUS_SUSPENDED, self::STATUS_COMPLETED, self::STATUS_REFUSED, self::STATUS_PAYMENT_SENT,
		self::STATUS_REJECTED_BY_PLATFORM, self::STATUS_REVIEWED,
		self::STATUS_CANCELED, self::STATUS_ERROR, self::STATUS_ASK_FOR_DIRECT_PAYMENT, self::STATUS_FACTORED,
		self::STATUS_FACTORED_CONFIDENTIAL, self::STATUS_CHANGE_PAYMENT_ACCOUNT, self::STATUS_NOT_FACTORED,
		self::STATUS_INADMISSIBLE, self::STATUS_API_UPLOADED, self::STATUS_API_VALIDATED, self::STATUS_API_RECEIVED,
		self::STATUS_API_SENT, self::STATUS_API_REJECTED, self::STATUS_API_ACCEPTED, self::STATUS_API_INVALID,
	];

	/**
	 * Statuts qui bloquent la progression normale de la facture vers le paiement : échecs
	 * techniques du pipeline FE (routage, format, rejet du PPF ou de la plateforme agréée) ET décisions métier
	 * négatives de l'acheteur (refus, litige, suspension, annulation). Utilisé pour l'alerte
	 * visuelle côté facture (cf. selling\InvoiceUi::getSendInvoicingButton).
	 */
	const ERROR_STATUSES = [
		self::STATUS_ERROR,
		self::STATUS_REJECTED_BY_PLATFORM,
		self::STATUS_INADMISSIBLE,
		self::STATUS_API_REJECTED,
		self::STATUS_API_INVALID,
		self::STATUS_REFUSED,
		self::STATUS_DISPUTE,
		self::STATUS_SUSPENDED,
		self::STATUS_CANCELED,
	];

	/**
	 * Seuls ces statuts fr:* portent un ReasonCode qualifié dans le CDAR (cf. invoicing\EventUi::getReasonsByStatus).
	 */
	const WITH_REASON_STATUSES = [
		self::STATUS_APPROVED_PARTIALLY,
		self::STATUS_DISPUTE,
		self::STATUS_SUSPENDED,
		self::STATUS_REFUSED,
		self::STATUS_REJECTED_BY_PLATFORM,
		self::STATUS_INADMISSIBLE,
	];

	// Ne pas modifier l'ordre (cashed est le dernier fallback dans l'affichage des état d'une FE)
	const CLOSED_STATUSES = [
		self::STATUS_REFUSED, self::STATUS_CANCELED, self::STATUS_REJECTED_BY_PLATFORM, self::STATUS_CASHED,
	];

	/**
	 * Statuts pour lesquels la norme (G7.25, MDT-126 dans le groupe MDG-39 `notes`) demande un
	 * commentaire motivant la décision, en plus du ReasonCode.
	 */
	const WITH_NOTE_STATUSES = [
		self::STATUS_REFUSED,
		self::STATUS_SUSPENDED,
	];

	/**
	 * Statuts dont la note est écrite par l'acheteur ou le vendeur, et non par la plateforme : elle se
	 * montre telle quelle, sans passer par la traduction des messages du PPF. Un règlement peut porter
	 * le commentaire libre de l'outil qui l'a constaté, comme « Payment received via Chargebee ».
	 */
	const PARTY_NOTE_STATUSES = [
		self::STATUS_SUSPENDED,
		self::STATUS_REFUSED,
		self::STATUS_PAYMENT_SENT,
		self::STATUS_CASHED,
	];

	const REJECTED_STATUSES = [
		self::STATUS_API_REJECTED,
		self::STATUS_REJECTED_BY_PLATFORM,
	];

	/**
	 * Statuts pour lesquels il est inutile de redemander la facture à la PA : elle a été refusée,
	 * annulée, rejetée ou jugée non conforme, donc la PA n'a pas forcément de données à nous rendre,
	 * et réessayer à chaque resynchronisation ne ferait que la rappeler pour rien.
	 *
	 * STATUS_API_INVALID en fait partie : la PA a refusé le fichier à la validation (mesuré le
	 * 04/09/2026 sur douze factures dont le numéro portait une espace, BR-FR-02), elle ne lui
	 * donnera jamais de numéro, et le squelette resterait WAITING à chaque passage.
	 *
	 * Ne pas confondre avec « la facture n'évoluera plus » : STATUS_CASHED en fait partie mais
	 * n'est délibérément PAS listé ici. Une facture peut être encaissée alors que nous n'en avons
	 * encore que le squelette (les événements posent pdpStatus sans jamais rapporter le détail).
	 * L'exclure la figeait sans date ni tiers pour toujours, donc invisible au rapprochement bancaire.
	 *
	 * (cf. invoicing\Invoicing::acceptSynchronize() et InvoicingLib::whereNotSynchronized())
	 */
	const UNSYNCHRONIZABLE_STATUSES = [
		self::STATUS_REFUSED,
		self::STATUS_CANCELED,
		self::STATUS_REJECTED_BY_PLATFORM,
		self::STATUS_API_REJECTED,
		self::STATUS_API_INVALID,
	];

	/**
	 * Les étapes de l'envoi chez la PA (cf. invoicing\InvoicingLib::fillSending()). Une facture tout
	 * juste envoyée en porte souvent une avant que la PA n'en rende le contenu.
	 */
	const SENDING_STATUSES = [
		self::STATUS_API_UPLOADED,
		self::STATUS_API_VALIDATED,
		self::STATUS_API_RECEIVED,
		self::STATUS_API_SENT,
		self::STATUS_API_ACCEPTED,
	];

	const DEAD_STATUSES = [
		self::STATUS_REFUSED,
		self::STATUS_CANCELED,
		self::STATUS_REJECTED_BY_PLATFORM,
		self::STATUS_INADMISSIBLE,
		self::STATUS_API_REJECTED,
		self::STATUS_API_INVALID,
	];

	/**
	 * Délai minimum entre deux resynchronisations déclenchées par l'affichage de la page
	 * d'une facture (cf. invoicing\InvoicingLib::synchronizeOnVisit()).
	 */
	const SYNCHRONIZE_VISIT_DELAY = 120;

	/**
	 * Délai minimum entre deux resynchronisations d'une même facture par la file
	 * (cf. invoicing\InvoicingLib::synchronize()). La file tourne toutes les deux secondes : sans
	 * ce délai, une facture que la PA laisse incomplète était redemandée à chaque tour, soit
	 * 190 appels par minute mesurés le 04/09/2026 sur douze factures.
	 */
	const SYNCHRONIZE_CRON_DELAY = 300;

	/**
	 * Une facture listée par la PA dont le détail n'a pas pu être lu est posée non lue
	 * (cf. invoicing\Invoicing::isUnread()) : le curseur de la liste avance sans la perdre. Un refus de
	 * la PA peut être définitif, et la redemander au rythme de SYNCHRONIZE_CRON_DELAY coûterait douze
	 * appels par heure et par facture pour rien. Elle est donc redemandée au plus une fois toutes les
	 * UNREAD_RETRY_DELAY secondes, pendant UNREAD_RETRY_DAYS jours après sa pose, puis abandonnée avec un
	 * signal (cf. invoicing\InvoicingLib::synchronize()).
	 */
	const UNREAD_RETRY_DELAY = 3600;
	const UNREAD_RETRY_DAYS = 14;

	/**
	 * Durée pendant laquelle une facture émise dont nous n'avons que le squelette est dite en cours
	 * d'envoi (cf. invoicing\InvoicingLib::fillSending()). La PA rend d'ordinaire la facture en
	 * quelques minutes : douze passages de la file sans réponse ne relèvent plus de l'attente.
	 */
	const SENDING_DELAY = 12 * self::SYNCHRONIZE_CRON_DELAY;

}
