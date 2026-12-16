<?php
namespace account;

/**
 * Vocabulaire :
 * Actif              Asset
 * Actif immobilisé   Fixed Asset
 * Actif circulant    Current Asset
 * Capitaux propres   Equity
 * Dettes             Debts
 * Passif             Liability
 * Immobilisation     Asset
 * Amortissement      Amortization
 * Dépréciation       Depreciation
 * Provision          Provision
 * Extourne           Reversal
 * FNP                Accrued Expense (Facture Non Parvenue)
 * FAE                Accrued Income (Facture À Établir)
 * CCA                Prepaid Expense (Charge Constatée d'Avance)
 * PCA                Prepaid Income (Produit Constaté d'Avance)
 * Report à nouveau   Retained Earnings
 * Subvention         Grant
 */
class AccountSetting extends \Settings {

	// Morte : la clé des routes ->remote() vit dans Lime::setRemoteKey(). Gardée tant que les
	// fichiers secret.c.php, qui ne sont pas versionnés, la posent encore.
	public static $remoteKey;

	const FIRST_CUSTOM_ID = 100000;

	const IS_ANCILLARY_ACTIVE = FALSE;

	/* Référence de l'obligation de TVA d'une structure qui n'en a pas posé : la DGFiP la numérote TVA1 sauf obligation
	 * multiple, et le compte rendu accepté renvoie la bonne (R-44, R-80). */
	const string ROF_DEFAULT = 'TVA1';

	// Structures en bêta de l'activité annexe (multi-activités), ouverte à toutes par IS_ANCILLARY_ACTIVE
	#[\ClosedSource]
	const ANCILLARY_STRUCTURE_BETA_PROD = [];

	#[\ClosedSource]
	const ANCILLARY_STRUCTURE_BETA_DEV = [];

	const ANCILLARY_STRUCTURE_BETA = (LIME_ENV === ENV_DEV) ? [\structure\FixtureLib::F1, ...self::ANCILLARY_STRUCTURE_BETA_DEV] : self::ANCILLARY_STRUCTURE_BETA_PROD;

	const ANCILLARY_FORBIDDEN_PREFIXES = [self::PRODUCT_PAC_DIRECT_ACCOUNT_CLASS, self::INCOME_GRANT_CLASS, self::PRODUCT_ASSET_VALUE_CLASS];

	// Les charges d'un moyen d'exploitation, local ou matériel, qui peuvent porter une part de l'activité annexe :
	// le § 440 de BOI-BA-CHAMP-10-40 les répartit au temps d'utilisation, et en exclut les frais généraux, dont
	// l'eau et l'énergie consommées indifféremment (6061 hors carburant). Le 6168 assure des personnes, pas un bien.
	const ANCILLARY_SHARED_CLASSES = [self::CHARGE_FUEL_ACCOUNT_CLASS, self::CHARGE_LEASING_ACCOUNT_CLASS, self::CHARGE_RENTAL_ACCOUNT_CLASS, self::CHARGE_RENTAL_EXPENSES_ACCOUNT_CLASS, self::REPAIR_CHARGE_CLASS, self::CHARGE_INSURANCE_ACCOUNT_CLASS];
	const ANCILLARY_SHARED_EXCLUDED_CLASSES = [self::CHARGE_PERSONAL_INSURANCE_ACCOUNT_CLASS];

	// CLASSES GÉNÉRALES
	const CAPITAL_GENERAL_CLASS = 1;
	const ASSET_GENERAL_CLASS = 2;
	const STOCK_GENERAL_CLASS = 3;
	const THIRD_PARTY_GENERAL_CLASS = 4;
	const FINANCIAL_GENERAL_CLASS = 5;
	const CHARGE_ACCOUNT_CLASS = 6;
	const PRODUCT_ACCOUNT_CLASS = 7;

	const ASSET_CLASSES = [self::ASSET_GENERAL_CLASS];
	const LIABILITY_CLASSES = [self::CAPITAL_CLASS, self::STOCK_GENERAL_CLASS, self::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS, self::FINANCIAL_GENERAL_CLASS];

	const CAPITAL_AND_RESERVES_CLASS = 10; // Capital et réserves
	const CAPITAL_CLASS = 101; // Capital
	const CAPITAL_UNCALLED_CLASS = '1011'; // Capital souscrit - non appelé
	const CAPITAL_CALLED_PAID_CLASS = '1013'; // Capital souscrit - appelé, versé
	const SHAREHOLDERS_UNCALLED_CAPITAL_CLASS = '109'; // Actionnaires : capital souscrit - non appelé
	const OWNER_S_ACCOUNT_CLASS = 108; // Compte de l'exploitant
	const LEGAL_RESERVE_CLASS = '1061'; // Réserve légale
	const RETAINED_EARNINGS_CLASS = 11; // Report à nouveau
	const PROFIT_RETAINED_CLASS = '110';
	const LOSS_RETAINED_CLASS = '119';
	const RESULT_CLASS = 12; // Résultat
	const PROFIT_RESULT_CLASS = '120';
	const LOSS_RESULT_CLASS = '129';
	const GRANT_ASSET_CLASS = '13';
	const REGULATED_PROVISIONS_CLASS = '14';
	const EQUIPMENT_GRANT_CLASS = '131'; // Subventions d'équipement octroyée
	const LOANS_CLASS = 16;
	const BANK_LOANS_CLASS = '164'; // Emprunts auprès des établissements de crédit
	const BOND_PREMIUM_CLASS = 169; // Primes de remboursement des emprunts
	const LOAN_ACCRUED_INTERESTS_CLASS = '1688'; // Intérêts courus
	// Chaque sous-compte d'intérêts courus des emprunts que les plans prévoient : en dev, aucun compte intitulé
	// « intérêts courus » n'est hors de ces racines (592 bases lues le 16/10/2026)
	const LOAN_ACCRUED_INTERESTS_CLASSES = ['1618', '1638', '1648', '1658', '1668', '16748', '16758', self::LOAN_ACCRUED_INTERESTS_CLASS];

	const WAITING_ACCOUNT_CLASS = 47; // Comptes d'attente
	const WAITING_ACCOUNT_SUBCLASS = 471; // Compte d'attente
	const OTHER_DEBTORS_CREDITORS_ACCOUNT_SUBCLASS = 467; // Autres comptes débiteurs ou créditeurs
	const WAITING_ACCOUNT_CLASSES = [470, 471, 472, 473]; // Comptes d'attente
	const OTHER_THIRD_PARTY_CLASS = '46'; // Débiteurs divers et créditeurs divers

	// IMMOBILISATIONS
	const INTANGIBLE_ASSETS_CLASS = 20; // Immobilisations incorporelles
	const TANGIBLE_ASSETS_CLASS = 21; // Immobilisations corporelles
	const IN_CONSTRUCTION_ASSETS_CLASS = 213; // Immobilisations en cours de construction
	const CONCESSION_ASSETS_CLASS = 22; // Immobilisations mises en concession
	const IN_PROGRESS_ASSETS_CLASS = 23; // Immobilisations en cours
	const TANGIBLE_LIVING_ASSETS_CLASS = 24; // Immobilisations corporelles biens vivants
	const TRANSPORT_ASSETS_CLASS = '2182'; // Matériel de transport
	const FINANCIAL_ASSETS_CLASSES = ['26', '27']; // Participations, autres immobilisations financières
	const PARTICIPATING_INTERESTS_CLASS = '261'; // Titres de participation, ceux qu'un apport en société reçoit d'ordinaire
	// Des titres se cèdent par le panneau Céder. Les créances rattachées (267, 268, 274, 276), les versements
	// restant à effectuer (269, 279) et les dépôts (275) se remboursent sans cession, et un TIAP (273) se
	// solde net au 7672 ou au 6672, que le panneau n'écrit pas.
	const FINANCIAL_ASSETS_NOT_DISPOSABLE_CLASSES = ['267', '268', '269', '273', '274', '275', '276', '279'];
	const COOPERATIVE_SHARES_CLASSES = ['262', '2715']; // Parts sociales, que la coopérative rembourse au nominal
	// Ce qui s'achète à un fournisseur d'immobilisations (PCG art. 1214-40). Les titres et les prêts
	// (26, 27) se règlent par leurs propres comptes, et 28, 29 sont des amortissements et des dépréciations.
	const ASSET_PURCHASE_CLASSES = [self::INTANGIBLE_ASSETS_CLASS, self::TANGIBLE_ASSETS_CLASS, self::CONCESSION_ASSETS_CLASS, self::IN_PROGRESS_ASSETS_CLASS, self::TANGIBLE_LIVING_ASSETS_CLASS];

	// Immos non amortissables
	const ASSET_LEASEHOLD_RIGHTS_CLASS = 206; // Droit au bail
	const ASSET_GOODWILL_CLASS = 207; // Fonds commercial
	const ASSET_LANDS_CLASS = 211; // Terrains
	const NON_AMORTIZABLE_IMPROVEMENTS_CLASS = '2125';
	const DEPOSIT_CLASS = '275'; // Dépôts et cautionnements versés

	// Comptes de charges où se cache le plus souvent une immobilisation passée en charge par erreur.
	// Le livret AFOCG vise les 6023-6028, 6066 et 615 du plan général ; le plan agricole d'OTF les
	// range en 6063 et 615, et l'ordinateur ou le mobilier de bureau en 6064. Le reste du 602
	// (carburant, emballages, denrées) franchit lui aussi le seuil sans jamais rien cacher : mesuré
	// sur les données de dev, il apportait 34 lignes de bruit pour 68 lignes de signal, il est écarté.
	const SMALL_EQUIPMENT_CHARGE_CLASS = '6063'; // Fournitures d'entretien et de petit équipement
	const OFFICE_SUPPLIES_CHARGE_CLASS = '6064'; // Fournitures administratives
	const REPAIR_CHARGE_CLASS = '615'; // Entretien et réparations
	const HIDDEN_ASSET_CHARGE_CLASSES = [self::SMALL_EQUIPMENT_CHARGE_CLASS, self::OFFICE_SUPPLIES_CHARGE_CLASS, self::REPAIR_CHARGE_CLASS];

	// Tolérance des biens de faible valeur : un matériel, un outillage, un mobilier ou un matériel de
	// bureau, un logiciel d'une valeur unitaire hors taxes n'excédant pas ce montant peut rester en
	// charge. Le même plafond dispense d'identifier un composant, ce qui le rend valable pour le 615.
	// (BOI-BIC-CHG-20-30-10 § 20, 30 et 40 ; BOI-BIC-CHG-20-10-10 § 90)
	const ASSET_THRESHOLD = 500;

	// AMORTISSEMENTS, DÉPRÉCIATIONS ET PROVISIONS
	const PROVISION_CLASS = 15;
	const EXCESS_AMORTIZATION_CLASS = 145;
	const INVESTMENT_GRANT_AMORTIZATION_CLASS = '139'; // Subventions d'investissement inscrites au CdR
	const INVESTMENT_GRANT_TO_RESULT_CLASS = '747'; // Quote-part des subventions d'investissement virées au résultat de l'exercice
	const ASSET_AMORTIZATION_GENERAL_CLASS = 28;
	const ASSET_AMORTIZATION_INTANGIBLE_CLASS = 280;
	const ASSET_AMORTIZATION_TANGIBLE_CLASS = 281;
	const ASSET_AMORTIZATION_TANGIBLE_LIVING_CLASS = 284;
	const ASSET_DEPRECIATION_CLASS = 29;
	const STOCK_DEPRECIATION_CLASS = 39;
	const THIRD_PARTY_DEPRECIATION_CLASS = 49;
	const FINANCIAL_DEPRECIATION_CLASS = 59;
	const ASSETS_AMORTIZATION_CHARGE_CLASS = '6811'; // Dotation aux amortissements sur immos corporelles et incorpo
	const EXCESS_AMORTIZATION_CHARGE_CLASS = '68725'; // Dotations aux amortissements dérogatoires, subdivision du 6872 (PCG, art. 1221-68)
	const EXCESS_AMORTIZATION_RECOVERY_CLASS = '78725'; // Reprises sur amortissements dérogatoires, subdivision du 7872 (PCG, art. 1222-78)
	const INTANGIBLE_ASSETS_AMORTIZATION_CHARGE_CLASS = '68111'; // Dotation aux amortissements sur immos incorporelles
	const TANGIBLE_ASSETS_AMORTIZATION_CHARGE_CLASS = '68112'; // Dotation aux amortissements sur immos corporelles
	const RECEIVABLES_ON_ASSET_DISPOSAL_CLASS = '462'; // Créances sur cessions d'immobilisations
	const RECOVERY_NORMAL_ON_ASSET_DEPRECIATION = '7816'; // Reprises sur dépréciations des immobilisations
	const RECOVERY_EXCEPTIONAL_ON_ASSET_DEPRECIATION = '7876'; // Reprises sur dépréciations exceptionnelles
	const DOTATION_NORMAL_ON_ASSET_DEPRECIATION = '6816'; // Dotations aux dépréciations des immobilisations
	const DOTATION_EXCEPTIONAL_ON_ASSET_DEPRECIATION = '6876'; // Dotations aux dépréciations exceptionnelles
	const DOTATION_FINANCIAL_ON_ASSET_DEPRECIATION = '6866'; // Dotations pour dépréciation des éléments financiers
	const DEPRECIATION_TRANSFER_CHARGE_CLASS = '6871'; // Dotation du transfert annuel d'une dépréciation aux amortissements (avis CNC 2006-12, sous PCG, art. 214-18)
	const RECOVERY_FINANCIAL_ON_ASSET_DEPRECIATION = '7866'; // Reprises sur dépréciations des éléments financiers

	// STOCKS
	const STOCK_RAW_MATERIALS_CLASS = '31'; // Stock de matières premières
	const STOCK_OTHER_SUPPLIES_CLASS = '32'; // Stock d'autres approvisionnements
	const STOCK_GOODS_IN_PRODUCTION_CLASS = '33'; // Stock d'encours de production de biens
	const STOCK_SERVICES_IN_PROGRESS_CLASS = '34'; // Stock d'encours de production de services
	const STOCK_PRODUCTS_CLASS = '35'; // Stock de produits finis
	const STOCK_GOODS_CLASS = '37'; // Stock de produits finis

	// Contrepartie de l'écriture d'inventaire. Volontairement à la racine : la correspondance fine
	// compte de stock => compte de variation existe dans STOCK_VARIATION_CLASSES, mais elle ne
	// couvre que 8 des 34 comptes de stock relevés sur la copie de production — ni les 301, ni les
	// 374, ni les 355, les plus fréquents. Nommer la racine est juste dans tous les cas.
	const STOCK_VARIATION_SUPPLIES_CLASS = '603'; // Variation des stocks d'approvisionnements et de marchandises
	const STOCK_VARIATION_PRODUCTS_CLASS = '713'; // Variation des stocks de produits et d'en-cours
	const PRODUCED_STOCK_CLASS = '71'; // Production stockée, dont 712 et 713

	// CLASSES de TVA
	const VAT_CLASS = 445;
	const VAT_TO_PAY_INTRACOM_CLASS = '4452'; // TVA due intracommunautaire
	const VAT_SETTLEMENT_CLASS_PREFIX = '4455'; // Taxes sur le chiffre d'affaires à décaisser, dont 44551
	const VAT_DEBIT_CLASS = '44551'; // TVA à décaisser
	const VAT_DEDUCTIBLE_INTRACOM_CLASS = '445662'; // TVA déductible intracommunautaire
	const VAT_BUY_CLASS_PREFIX = '4456'; // TVA déductible
	const VAT_BUY_CLASS_ACCOUNT = '44566'; // TVA déductible s/ABS
	const VAT_TO_REGULATE_CLASS = '4458'; // TVA à régulariser
	const VAT_TO_REGULATE_DEPOSIT_CLASS = '44587'; // TVA sur le CA à établir (acompte)
	const VAT_DEPOSIT_CLASS = '44581'; // Acompte de TVA (état)
	const VAT_REIMBURSE_CLASS = '44583'; // Remboursement de TVA
	const VAT_CHARGES_TO_PAY_CLASS = '44586'; // TVA à payer (FNP)
	const VAT_CHARGES_TO_COLLECT_CLASS = '44587'; // TVA à payer (FAE
	const VAT_SELL_PENDING_CLASS = '44588'; // TVA collectée en attente d'encaissement (engagement, exigibilité sur les encaissements)
	const VAT_BUY_PENDING_CLASS = '44589'; // TVA déductible en attente de paiement
	// TVA déduite sur facture non réglée : en trésorerie, la contrepartie, créditrice, de la TVA d'une facture de biens
	// qu'une déclaration déduit avant son règlement, soldée au règlement. Le BOI-TVA-SECT-80-30-50-10 § 90 qui fonde cette
	// inscription ne vise que les exploitants agricoles au régime simplifié des bénéfices agricoles (CGI, art. 69 II)
	const VAT_BUY_UNPAID_DEDUCTED_CLASS = '44585';
	const VAT_DEDUCTED_TO_REVERSE_CLASS = '44552'; // TVA antérieurement déduite à reverser
	const VAT_ASSET_CLASS = '44562'; // TVA déductible s/immo
	const VAT_CREDIT_CLASS = '44567'; // Crédit de TVA à reporter
	const VAT_SELL_CLASS_PREFIX = '4457'; // TVA collectée
	const VAT_SELL_CLASS_ACCOUNT = '44571'; // TVA collectée
	const TAXES_TO_PAY_CLASS = '438'; // État - charges à payer
	const TAXES_TO_GET_CLASS = '439'; // État - produits à recevoir
	const ASSOCIATE_ACCOUNT_CLASS = '455'; // Compte courant d'associé
	const ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS = '4551'; // Compte courant d'associé
	const ASSOCIATE_ACCOUNT_BLOCKED_CLASS = '4552'; // Comptes bloqués d'associés au plan agricole (règlement ANC 2020-04, art. 131-1)
	const ASSOCIATE_ACCOUNT_INTEREST_CLASS = '4558'; // Intérêts courus (PCG, art. 1131-3 II)
	const ASSOCIATE_ACCOUNT_OPPOSITE_CLASS = '4559'; // Opérations de sens contraire (PCG, art. 1131-4 II)

	// BANQUE
	const FINANCIAL_INTERNAL_TRANSFER_CLASS = 58; // Virements internes

	// CHARGES
	const CHARGE_BUY_ACCOUNT_CLASS = 60;
	const EXTERNAL_CHARGE_BUY_ACCOUNT_CLASS = 61;
	const OTHER_EXTERNAL_CHARGE_BUY_ACCOUNT_CLASS = 62;
	const SHIPPING_CHARGE_ACCOUNT_CLASS = '624';
	const CHARGE_TURNOVER_UNRECUPERABLE_ACCOUNT_CLASS = 6352;
	const CHARGES_OTHER_CLASS = '658'; // Pénalités et autres charges
	const CHARGES_EXCEPTIONAL_OTHER_CLASS = '678'; // Autres charges exceptionnelles
	const CHARGE_FINANCIAL_ACCOUNT_CLASS = 66;
	const CHARGE_INSURANCE_ACCOUNT_CLASS = 616;
	const CHARGE_TAX_ACCOUNT_CLASS = 63; // Impôts, taxes et versements assimilés
	const CHARGE_SPECIFIC_TAX_CLASS = '634'; // Taxes spécifiques sur les produits de l'exploitation
	// Les charges qui reviennent tous les mois, où un mois sans écriture cache le plus souvent une
	// facture oubliée. 6063 et 6064, des fournitures achetées au besoin, en sont écartés.
	const CHARGE_UTILITIES_ACCOUNT_CLASS = '6061'; // Eau, énergie, carburant
	const CHARGE_FUEL_ACCOUNT_CLASS = '60614'; // Carburant non stocké
	const CHARGE_LEASING_ACCOUNT_CLASS = '612'; // Redevances de crédit-bail
	const CHARGE_RENTAL_ACCOUNT_CLASS = '613'; // Locations
	const CHARGE_RENTAL_EXPENSES_ACCOUNT_CLASS = '614'; // Charges locatives
	const CHARGE_MAINTENANCE_ACCOUNT_CLASS = '6156'; // Maintenance
	const CHARGE_TELECOMMUNICATIONS_ACCOUNT_CLASS = '626'; // Frais postaux et de télécommunications
	const PERIODIC_CHARGE_CLASSES = [self::CHARGE_UTILITIES_ACCOUNT_CLASS, self::CHARGE_LEASING_ACCOUNT_CLASS, self::CHARGE_RENTAL_ACCOUNT_CLASS, self::CHARGE_RENTAL_EXPENSES_ACCOUNT_CLASS, self::CHARGE_MAINTENANCE_ACCOUNT_CLASS, self::CHARGE_INSURANCE_ACCOUNT_CLASS, self::CHARGE_TELECOMMUNICATIONS_ACCOUNT_CLASS];
	// Les charges qui servent souvent à la fois l'exploitation et la vie privée, dont la clôture propose
	// de sortir la part privée. Le carburant est dans 6061, avec l'eau et l'énergie.
	const CHARGE_MOVABLE_REPAIR_ACCOUNT_CLASS = '6155'; // Entretien et réparations sur biens mobiliers
	const CHARGE_TRAVEL_ACCOUNT_CLASS = '6251'; // Voyages et déplacements
	const PRIVATE_SHARE_CHARGE_CLASSES = [self::CHARGE_UTILITIES_ACCOUNT_CLASS, self::CHARGE_MOVABLE_REPAIR_ACCOUNT_CLASS, self::CHARGE_INSURANCE_ACCOUNT_CLASS, self::CHARGE_TRAVEL_ACCOUNT_CLASS, self::CHARGE_TELECOMMUNICATIONS_ACCOUNT_CLASS];
	const CHARGE_PERSONAL_INSURANCE_ACCOUNT_CLASS = '6168'; // Autres primes d'assurance, dont l'assurance décès invalidité
	const CHARGE_SHIPPING_ACCOUNT_CLASS = 624;
	const CHARGE_AMORTIZATION_OPERATING_ACCOUNT_CLASS = 681;
	const CHARGE_DEPRECIATION_PROVISION_ACCOUNT_CLASS = 68; // Dotations aux amortissements, dépréciations et provisions
	const CHARGE_PROFIT_TAX_ACCOUNT_CLASS = 69; // Participation des salariés, impôts sur les bénéfices
	const CHARGE_COMMISSION_ACCOUNT_CLASS = 6222; // Commissions et courtages sur ventes
	const CHARGE_FEES_ACCOUNT_CLASS = '622'; // Rémunérations d'intermédiaires et honoraires
	const CHARGE_BANK_ACCOUNT_CLASS = 627;
	const CHARGE_BANK_INTERESTS_ACCOUNT_CLASS = 661;
	// Les intérêts que porte le tableau d'amortissement d'un emprunt. Au plan agricole, 6614 (crédits de
	// campagne), 6616 (participations), 6617 (crédits fournisseurs) et 6618 (agios) n'y figurent pas ; au
	// plan général, seul 6611 porte les intérêts des emprunts, et 66117 ceux des dettes rattachées à des
	// participations.
	const LOAN_INTEREST_CLASSES_AGRICULTURAL_PLAN = ['6611', '6612', '6613'];
	const LOAN_INTEREST_CLASSES_GENERAL_PLAN = ['6611'];
	const LOAN_INTEREST_EXCLUDED_GENERAL_PLAN = ['66117'];
	const CHARGE_RECEIVABLE_LOSS_ACCOUNT_CLASS = 664; // Pertes sur créances
	const CHARGE_ESCOMPTES_ACCOUNT_CLASS = 665; // Escomptes accordés
	const PRODUCT_ESCOMPTES_ACCOUNT_CLASS = 765; // Escomptes obtenus
	const CHARGE_OTHER_FINANCIAL_ACCOUNT_CLASS = 668; // Autres charges financières
	const CHARGE_AMORTIZATION_EXCEPTIONAL_ACCOUNT_CLASS = 687;
	const CHARGE_AMORTIZATION_FINANCIAL_ACCOUNT_CLASS = 686;
	const CHARGE_OTHER_ACCOUNT_CLASS = 65; // Autres charges de gestion courante
	const CHARGE_EXCEPTIONAL_ACCOUNT_CLASS = 67;
	const CHARGE_ASSET_NET_VALUE_CLASS = '657'; // VNC
	const CHARGE_BAD_DEBT_CLASS = '654'; // Pertes sur créances irrécouvrables
	const CHARGE_JOINT_RESULT_CLASS = '655'; // Quote-part de résultat sur opérations faites en commun
	const CHARGE_EXCHANGE_LOSS_CLASS = '656'; // Pertes de change sur créances et dettes commerciales
	const CHARGE_FINANCIAL_EXCHANGE_LOSS_CLASS = '666'; // Pertes de change financières
	const CHARGE_FINANCIAL_ASSET_DISPOSAL_CLASS = '667'; // Charges sur cessions d'éléments financiers
	const CHARGE_FINANCIAL_ASSET_NET_VALUE_CLASS = '6671'; // Valeurs comptables des immobilisations financières cédées

	/**
	 * Les comptes exceptionnels que le règlement ANC 2022-06 retire du plan pour les exercices ouverts
	 * à compter du 1er janvier 2025 (son article 27, qui laisse le choix avant). Le plan agricole les
	 * porte encore : ils naissent inactifs dans un tel exercice, et les cessions passent en 657 et 757.
	 * La date vaut pour tous les comptes que le règlement retire, CHARGE_TRANSFER_CLASSES_CLOSED compris.
	 */
	const EXCEPTIONAL_CLASSES_CLOSED = ['671', '675'];
	const EXCEPTIONAL_CLASSES_CLOSED_FROM = '2025-01-01';

	// Le 79, transferts de charges, que le même règlement retire du plan à la même date (le règlement
	// ANC 2022-06, art. 1). Il naît inactif comme les deux précédents, mais n'est pas un compte
	// exceptionnel : les points de clôture qui relèvent ceux-ci ne le lisent pas.
	const CHARGE_TRANSFER_CLASSES_CLOSED = ['79'];

	// Leurs pendants en produits, retirés par le même article : le plan les garde actifs, la clôture
	// signale seulement les écritures qu'ils portent. Les 672 et 772 restent.
	const EXCEPTIONAL_PRODUCT_CLASSES_CLOSED = ['771', '775', '777'];

	// PRODUITS
	const PRODUCT_SOLD_ACCOUNT_CLASS = 70;
	const PRODUCT_FINISHED_ACCOUNT_CLASS = '701'; // Ventes de produits finis, ventilées en 7011 à 7014 au plan agricole
	const PRODUCT_FINISHED_BREAKDOWN_CLASSES = ['7011', '7012', '7013', '7014']; // Cases EA à ED de la liasse BA
	const PRODUCT_SHIPPING_ACCOUNT_CLASS = 7085;
	const PRODUCT_SUBVENTION_ACCOUNT_CLASS = 74;
	const PRODUCT_OPERATING_SUBVENTION_ACCOUNT_CLASS = 741;
	const PRODUCT_PAC_DIRECT_ACCOUNT_CLASS = 744;
	const INCOME_GRANT_CLASS = '745'; // Subventions au revenu
	const CAPITALIZED_PRODUCTION_ACCOUNT_CLASS = 72;
	const PRODUCT_OTHER_SUBVENTION_CLASS = 748;
	const PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS = 73;
	const OLD_PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS = 726;
	const PRODUCT_OTHER_ACCOUNT_CLASS = 75;
	const PRODUCT_OTHER_CLASS = '758'; // Indemnités et autres produits
	const PRODUCT_FINANCIAL_ACCOUNT_CLASS = 76;
	const PRODUCT_EXCEPTIONAL_ACCOUNT_CLASS = 77;
	const PRODUCT_AMORTIZATION_OPERATING_ACCOUNT_CLASS = 781;
	const PRODUCT_AMORTIZATION_EXCEPTIONAL_ACCOUNT_CLASS = 787;
	const PRODUCT_AMORTIZATION_FINANCIAL_ACCOUNT_CLASS = 786;
	const PRODUCT_ASSET_VALUE_CLASS = '757'; // Produits des cessions d'éléments d'actif
	const PRODUCT_ASSET_VALUE_CLOSED_CLASS = '775'; // Produits des cessions d'éléments d'actif, des exercices ouverts avant 2025 (règlement ANC 2022-06)
	const PRODUCT_FINANCIAL_ASSET_DISPOSAL_CLASS = '767'; // Produits sur cessions d'éléments financiers
	const PRODUCT_FINANCIAL_ASSET_VALUE_CLASS = '7671'; // Produits des cessions d'immobilisations financières
	const PRODUCT_INVESTMENTS_CLASS = 761; // Produits de participations
	const PRODUCT_FINANCIAL_ASSETS_CLASS = 762; // Produits des immos financières
	const PRODUCT_OTHER_RECEIVEABLE_CLASS = 763; // Revenus des autres créances
	const PRODUCT_OTHER_FINANCIAL_ACCOUNT_CLASS = 768; // Autres produits financiers
	const PRODUCT_SECURITIES_CLASS = '764'; // Revenus des valeurs mobilières de placement
	const PRODUCT_REVERSAL_CLASS = '78'; // Reprises sur amortissements, dépréciations et provisions
	const PRODUCT_CHARGE_TRANSFER_CLASS = '79'; // Transferts de charges


	// FINANCE
	const PLACEMENT_CLASS = '50'; // Valeurs mobilières de placement
	// Ni l'un ni l'autre n'est sur le relevé du placement : 509 porte ce qui reste à verser sur des titres
	// non libérés, 5088 les intérêts courus du plan général.
	const PLACEMENT_EXCLUDED_CLASSES = ['509', '5088'];
	const BANK_ACCOUNT_CLASS = '512';
	const CASH_ACCOUNT_CLASS = '53'; // caisse
	const CASH_SUB_ACCOUNT_CLASS = '531'; // caisse
	const PAYMENT_INSTITUTION_ACCOUNT_CLASS = '517'; // autres organismes financiers, où se tient un compte Stripe
	const CHECK_TO_COLLECT_CLASS = '5112'; // chèques à encaisser
	const CARD_TO_COLLECT_CLASS = '5115'; // paiements par carte à encaisser
	const DEFAULT_BANK_ACCOUNT_LABEL = '5121';
	
	const INTERESTS_TO_PAY_CLASS = '1648';
	const INTERESTS_TO_GET_CLASS = '2768';

	// TIERS
	const THIRD_ACCOUNT_SUPPLIER_CLASS = '40'; // Fournisseurs et comptes rattachés
	const THIRD_ACCOUNT_CUSTOMER_CLASS = '41'; // Clients et comptes rattachés
	const THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS = '401';
	const THIRD_ACCOUNT_ASSET_SUPPLIER_DEBT_CLASS = '404';
	const THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS = '408';
	const THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS = '409';
	const THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS = '411';
	const THIRD_ACCOUNT_RECEIVABLE_DOUBTFUL_CLASS = '416';
	const THIRD_ACCOUNT_RECEIVABLE_DEPRECIATION_CLASS = '491'; // Dépréciations des comptes de clients
	const THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS = '4181';
	const THIRD_ACCOUNT_RECEIVABLE_DEPOSIT_CLASS = '419';
	const THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS = '4191';
	const THIRD_ACCOUNT_GRANT_TO_GET_CLASS = '441'; // État - subventions à recevoir
	const STATE_PRODUCT_TO_RECEIVE_CLASS = '4482'; // État - Produits à recevoir
	const OTHER_DEBTOR_CLASS = '467'; // Divers comptes débiteurs et produits à recevoir
	const THIRD_ACCOUNT_SUPPLIER_DEBT_CLASSES = [self::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, self::THIRD_ACCOUNT_ASSET_SUPPLIER_DEBT_CLASS];
	const THIRD_ACCOUNT_DEBT_CLASSES = [self::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS, self::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, self::THIRD_ACCOUNT_ASSET_SUPPLIER_DEBT_CLASS];
	const EMPLOYEE_DUE_CLASS = '421'; // Personnel - rémunérations dues
	const EMPLOYEE_ADVANCE_CLASS = '425'; // Personnel - avances et acomptes
	const EMPLOYEE_TO_PAY_CLASS = '428';
	const SOCIAL_TO_PAY_CLASS = '438';
	const SOCIAL_TO_GET_CLASS = '438';

	// Le rapprochement des cotisations sociales de fin d'exercice se joue entre ces deux comptes :
	// la charge de l'année d'un côté, ce qui reste dû à la caisse de l'autre.
	const MSA_CLASS = '431'; // Mutualité Sociale Agricole
	const PERSONAL_SOCIAL_CHARGE_CLASS = '646'; // Cotisations sociales personnelles de l'exploitant
	const PERSONAL_SALARY_CLASS = '644'; // Rémunération du travail de l'exploitant
	const EMPLOYEE_SOCIAL_CHARGE_CLASS = '645'; // Charges de sécurité sociale et de prévoyance des salariés
	const EMPLOYEE_MUTUAL_CHARGE_CLASS = '6452'; // Cotisations aux mutuelles
	const CHARGE_WORKS_COUNCIL_CLASS = '6472'; // Versements au comité social et économique
	const CHARGE_STAFF_REFUND_CLASS = '649'; // Remboursements de charges de personnel
	const EMPLOYEE_OTHER_SOCIAL_CLASS = '437'; // Autres organismes sociaux
	const EMPLOYEE_SALARY_CLASS = '641'; // Rémunérations du personnel
	// Les rémunérations des associés d'exploitation (64116), des administrateurs et des gérants (64117) du
	// plan agricole n'ont pas de bulletin de paie, donc pas de ligne au récapitulatif annuel. Le plan général
	// n'a pas ces sous-comptes : l'exclusion n'y touche qu'une structure qui les aurait créés.
	const EMPLOYEE_SALARY_EXCLUDED_CLASSES = ['64116', '64117'];

	// Le plan sépare proprement l'exploitant (646) des salariés (645) côté charges, mais pas côté
	// tiers : tout ce qui va à la MSA atterrit sous 431, part salariale comprise. Celle-ci relève
	// d'un autre sujet que les cotisations personnelles, elle est donc écartée du rapprochement.
	const MSA_EMPLOYEE_CLASS = '4311'; // MSA Salariés


	public static $summaryAccountingBalanceCategories;


	// Charges et produits constatés d'avance
	const PREPAID_EXPENSE_CLASS = '486';  // Charge constatée d'avance
	const ACCRUED_EXPENSE_CLASS = '487'; // Produit constaté d'avance

	/**
	 * Comptes de charge qui correspondent à des prestations de services, par plan comptable.
	 *
	 * Sert à ventiler une opération autoliquidée entre acquisition intracommunautaire de biens
	 * (CGI, art. 256 bis) et achat de prestations auprès d'un assujetti non établi en France
	 * (art. 283-2), qui ne se déclarent pas sur la même ligne du CERFA.
	 *
	 * ⚠️ Le même numéro n'a pas le même sens d'un plan à l'autre : le 604 est « Achats d'études et
	 * prestations de services » au plan général, mais « Achat d'animaux » au plan agricole. D'où
	 * une table par plan et non une règle unique.
	 *
	 * Tout ce qui n'est pas listé ici est considéré comme un bien : achats stockés (601, 602),
	 * fournitures (606), marchandises (607) et immobilisations (classe 2).
	 */
	const AUTOLIQUIDATION_SERVICE_CLASSES = [
		\financialYear\FinancialYear::GENERAL => [
			self::EXTERNAL_CHARGE_BUY_ACCOUNT_CLASS, // 61 - services extérieurs
			self::OTHER_EXTERNAL_CHARGE_BUY_ACCOUNT_CLASS, // 62 - autres services extérieurs
			'604', // achats d'études et prestations de services
		],
		\financialYear\FinancialYear::AGRICULTURAL => [
			self::EXTERNAL_CHARGE_BUY_ACCOUNT_CLASS, // 61 - charges externes
			self::OTHER_EXTERNAL_CHARGE_BUY_ACCOUNT_CLASS, // 62 - autres services extérieurs
			'6051', // travaux par CUMA, entraide ou entrepreneur pour les productions végétales
			'6053', // travaux pour produits transformés
			'6054', // travaux pour les productions animales
		],
		\financialYear\FinancialYear::ASSOCIATION => [
			self::EXTERNAL_CHARGE_BUY_ACCOUNT_CLASS,
			self::OTHER_EXTERNAL_CHARGE_BUY_ACCOUNT_CLASS,
			'604',
		],
	];

	/**
	 * Le compte d'une vente d'abonnement que la structure n'a rangée nulle part, selon le plan de l'exercice (décidé
	 * le 2026-12-10). Le plan agricole ventile 701 par nature de produit et un abonnement peut en mêler plusieurs :
	 * aucun compte n'y convient d'office, la structure choisit.
	 */
	const PRODUCT_PASS_CLASSES = [
		\financialYear\FinancialYear::GENERAL => self::PRODUCT_FINISHED_ACCOUNT_CLASS,
		\financialYear\FinancialYear::AGRICULTURAL => NULL,
		\financialYear\FinancialYear::ASSOCIATION => self::PRODUCT_FINISHED_ACCOUNT_CLASS,
	];

	// Compte de stock => Compte de variation correspondant
	const STOCK_VARIATION_CLASSES = [ // Réfléchir à supprimer cette const au profit de 3* et 603*
		'311' => '60311', // 6031 MP & fournitures
		'312' => '60312',
		'321' => '60321', // 6032 Autres appros
		'322' => '60322',
		'323' => '60323',
		'324' => '60324',
		'325' => '60325',
		'326' => '60326',
		'327' => '60327',
		'328' => '60328',
		'329' => '60329',
		'361' => '60361', // ?
		'362' => '60362', // ?
		'371' => '60371', // 6037 Marchandises
		'372' => '60372',
		'331' => '71331', // Produits en cours
		'332' => '71332', // ?
		'341' => '71341', // Études en cours
		'342' => '71342', // ?
		'344' => '71344', // ?
		'351' => '71351', // Produits intermédiaires
		'353' => '71353', // ?
	];

	const VAT_RULES_ACCOUNTS = [
		\journal\Operation::VAT_0 => [
			self::CHARGE_INSURANCE_ACCOUNT_CLASS, self::CHARGE_BANK_ACCOUNT_CLASS, self::CHARGE_BANK_INTERESTS_ACCOUNT_CLASS, self::CHARGE_RECEIVABLE_LOSS_ACCOUNT_CLASS,
			self::CHARGE_OTHER_FINANCIAL_ACCOUNT_CLASS,
			// La cession de titres et d'immobilisations financières est exonérée (article 261 C du CGI, 1°, e, puis
			// article L213-142 du CIBS au 1er janvier 2027). Le préfixe couvre aussi les cessions de jetons (6674,
			// 7674), dont l'exonération dépend de ce que le jeton donne : cette raison ne vaut pas pour elles.
			self::CHARGE_FINANCIAL_ASSET_DISPOSAL_CLASS, self::PRODUCT_FINANCIAL_ASSET_DISPOSAL_CLASS,
			self::PRODUCT_INVESTMENTS_CLASS, self::PRODUCT_FINANCIAL_ASSETS_CLASS, self::PRODUCT_OTHER_RECEIVEABLE_CLASS, self::PRODUCT_OTHER_FINANCIAL_ACCOUNT_CLASS,
			// Les intérêts des valeurs mobilières de placement sont exonérés (article 261 C du CGI, 1°, a), et un
			// dividende ne rémunère aucune opération : aucun des deux n'est collecté
			self::PRODUCT_SECURITIES_CLASS,
			// Une cotisation de mutuelle paie une couverture : c'est une opération d'assurance, exonérée (article
			// 261 C du CGI, 2°), et non hors champ comme le reste du 645. Lue avant VAT_HC, l'entrée l'emporte.
			self::EMPLOYEE_MUTUAL_CHARGE_CLASS,
		],
		\journal\Operation::VAT_HC => [
			self::CAPITAL_AND_RESERVES_CLASS, self::RETAINED_EARNINGS_CLASS, self::RESULT_CLASS, self::GRANT_ASSET_CLASS, self::REGULATED_PROVISIONS_CLASS,
			self::PRODUCT_SUBVENTION_ACCOUNT_CLASS, self::PRODUCT_OTHER_ACCOUNT_CLASS, self::PRODUCT_EXCEPTIONAL_ACCOUNT_CLASS,
			self::CHARGE_EXCEPTIONAL_ACCOUNT_CLASS, self::FINANCIAL_INTERNAL_TRANSFER_CLASS,
			// Une cotisation sociale obligatoire de l'exploitant ne paie aucune livraison ni aucune prestation : elle
			// n'est pas une opération à titre onéreux au sens de l'article 256 du CGI, I, et aucune TVA ne s'y déduit
			self::PERSONAL_SOCIAL_CHARGE_CLASS,
			// La classe 6 rangerait salaires et cotisations des salariés en TVA déductible. Le salarié n'agit pas de
			// manière indépendante (article 256 A du CGI, puis article L211-22 du CIBS au 1er janvier 2027), et
			// une cotisation sociale ne paie aucune opération à titre onéreux (article 256 du CGI, I, puis
			// article L211-9 du CIBS et article L211-10 du CIBS).
			self::EMPLOYEE_SALARY_CLASS, self::EMPLOYEE_SOCIAL_CHARGE_CLASS,
			// L'exploitant n'est pas un salarié : sa rémunération ne paie aucune opération à titre onéreux entre un
			// fournisseur et un destinataire distincts (article 256 du CGI, I, puis articles L211-9 et L211-10 du CIBS)
			self::PERSONAL_SALARY_CLASS,
			// Écritures d'inventaire, impôts, reclassements, répartitions de résultat, pertes et sommes versées ou
			// reçues sans contrepartie : aucune n'est une opération à titre onéreux entre un fournisseur et un
			// destinataire (article 256 du CGI, I, puis articles L211-4, L211-9 et L211-10 du CIBS). La variation de
			// stock (603, 71) reprend un achat ou une vente qui porte déjà sa TVA. Les taxes spécifiques (634)
			// restent déductibles : une cotisation d'interprofession peut payer un service. L'exclusion précède sa
			// racine, que la table lit dans l'ordre.
			self::STOCK_VARIATION_SUPPLIES_CLASS, self::PRODUCED_STOCK_CLASS,
			self::CHARGE_DEPRECIATION_PROVISION_ACCOUNT_CLASS, self::PRODUCT_REVERSAL_CLASS, self::PRODUCT_CHARGE_TRANSFER_CLASS,
			'!'.self::CHARGE_SPECIFIC_TAX_CLASS, self::CHARGE_TAX_ACCOUNT_CLASS, self::CHARGE_PROFIT_TAX_ACCOUNT_CLASS,
			self::CHARGE_STAFF_REFUND_CLASS, self::CHARGE_WORKS_COUNCIL_CLASS,
			self::CHARGE_BAD_DEBT_CLASS, self::CHARGE_JOINT_RESULT_CLASS, self::CHARGE_EXCHANGE_LOSS_CLASS, self::CHARGE_ASSET_NET_VALUE_CLASS,
			self::CHARGE_FINANCIAL_EXCHANGE_LOSS_CLASS,
		],
		\journal\Operation::VAT_HCA => [self::CAPITALIZED_PRODUCTION_ACCOUNT_CLASS, self::PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS],
		\journal\Operation::VAT_STD_COLLECTED => ['!'.self::PRODUCT_ESCOMPTES_ACCOUNT_CLASS, self::PRODUCT_ACCOUNT_CLASS, self::CHARGE_ESCOMPTES_ACCOUNT_CLASS, self::VAT_SELL_CLASS_PREFIX],
		\journal\Operation::VAT_STD_DEDUCTIBLE => ['!'.self::CHARGE_ESCOMPTES_ACCOUNT_CLASS, self::CHARGE_ACCOUNT_CLASS, self::PRODUCT_ESCOMPTES_ACCOUNT_CLASS, self::VAT_BUY_CLASS_PREFIX]
	];

}

AccountSetting::$summaryAccountingBalanceCategories = AccountUi::getSummaryBalanceCategories();

?>
