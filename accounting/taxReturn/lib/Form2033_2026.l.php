<?php
namespace taxReturn;

/**
 * Formulaire 2033-SD de la société à l'impôt sur les sociétés au réel simplifié, tableaux 2033-A, 2033-B,
 * 2033-D et 2033-E (Cerfa n° 15948*08), millésime 2026. La correspondance suit la planche validée le 27/10/2026,
 * points S33-1 à S33-16, avec les quatre réponses du même jour (712 en 224, 1062 en 132, 73 en 230,
 * 747 en 226).
 *
 * Elle part de celle de la 2139 et garde ses règles : le préfixe le plus long l'emporte, un compte des
 * classes 4 et 5 se range selon le sens de son propre solde, et un compte qu'aucune case ne prend reste
 * non classé. Le formulaire ne cite aucun numéro de compte : chaque case se décide par son libellé et
 * la notice 2033-NOT-SD.
 */
class Form2033_2026Lib extends FormLib {

	/**
	 * La correspondance commune aux deux plans comptables.
	 *
	 * Le capital lit 109 en déduction, comme le 2139-A (K6). 12 va en report à nouveau avec 11 : en
	 * cours d'exercice, il ne porte que le résultat d'un exercice précédent pas encore affecté, le
	 * résultat de l'exercice étant celui du 2033-B (136).
	 *
	 * 455 créditeur va en comptes courants d'associés, comptes bloqués et intérêts courus compris
	 * (S33-9) ; 404, 405 et 4084 en autres dettes, la notice bornant les fournisseurs aux biens et
	 * services de l'exploitation (S33-10) ; 481 en charges constatées d'avance, une charge étalée
	 * (S33-12). 169 reste hors de toute case et bloque le dépôt, comme à la 2139 (Y3).
	 *
	 * Un 681 non subdivisé va avec les amortissements, que ses sous-comptes de dépréciation et de
	 * provision quittent par leur préfixe plus long (S33-6).
	 */
	const ACCOUNTS = [
		// 2033-A, actif : brut et amortissements
		['010', ['206', '207']],
		['012', ['2806', '2807', '2906', '2907']],
		['014', ['20', '232', '237']],
		['016', ['280', '290', '2932']],
		['028', ['21', '22', '23', '24']],
		['030', ['281', '282', '284', '291', '292', '293', '294']],
		['040', ['26', '27']],
		['042', ['296', '297']],
		['050', ['30', '31', '32', '33', '34', '35', '36', '38']],
		['052', ['39']],
		['060', ['37']],
		['062', ['397']],
		['070', ['491']],
		['074', ['495', '496', '497']],
		['080', ['50']],
		['080', ['52'], \journal\Operation::DEBIT],
		['156', ['52'], \journal\Operation::CREDIT],
		['082', ['59']],
		['084', ['53', '54']],
		['092', ['481', '486', '4886']],
		// Classes 4 et 5 : les tiers, selon le sens du solde de chaque compte
		['072', ['40', '41', '42', '43', '44', '45', '46', '47'], \journal\Operation::DEBIT],
		['175', ['40', '41', '42', '43', '44', '45', '46', '47'], \journal\Operation::CREDIT],
		['064', ['409'], \journal\Operation::DEBIT],
		['072', ['4096', '4097', '4098'], \journal\Operation::DEBIT],
		['166', ['400', '401', '402', '403', '408', '409', '4096', '4097', '4098'], \journal\Operation::CREDIT],
		['175', ['404', '405', '4084'], \journal\Operation::CREDIT],
		['068', ['410', '411', '412', '413', '416', '418', '419'], \journal\Operation::DEBIT],
		['164', ['419'], \journal\Operation::CREDIT],
		['175', ['4196', '4197', '4198'], \journal\Operation::CREDIT],
		['172', ['42', '43', '44'], \journal\Operation::CREDIT],
		['173', ['455'], \journal\Operation::CREDIT],
		['084', ['51', '58'], \journal\Operation::DEBIT],
		['156', ['51'], \journal\Operation::CREDIT],
		['175', ['58'], \journal\Operation::CREDIT],
		// 2033-A, passif
		['120', ['101', '102', '108', '109']],
		['124', ['105', '107']],
		['126', ['1061']],
		['130', ['1064']],
		['132', ['104', '106']],
		['134', ['11', '12']],
		['137', ['13']],
		['140', ['14']],
		['154', ['15']],
		['156', ['16', '17', '18', '519']],
		['175', ['269', '279', '509']],
		['174', ['487', '4887']],
		// 2033-B, produits
		['210', ['707', '7097']],
		['214', ['701', '702', '703', '709']],
		['218', ['704', '705', '706', '708', '7094', '7095', '7096', '7098']],
		['222', ['71']],
		['224', ['72', '712']],
		['226', ['74']],
		['230', ['73', '75', '781', '789', '79']],
		// 2033-B, charges
		['234', ['607', '6097']],
		['236', ['6036', '6037']],
		['238', ['601', '602', '609']],
		['240', ['603']],
		['242', ['605', '606', '608', '6095', '6096', '6098', '61', '62']],
		['244', ['63']],
		['250', ['641', '644', '648']],
		['252', ['645', '646', '647', '649']],
		['254', ['681']],
		['256', ['6815', '6816', '6817', '689']],
		['262', ['65', '691']],
		['306', ['695', '696', '697', '698', '699']],
		// 2033-B, financier et exceptionnel
		['280', ['76', '786', '796']],
		['290', ['77', '787', '797']],
		['294', ['66', '686']],
		['300', ['67', '687']],
	];

	/**
	 * 604 et 6094 : achats d'animaux au plan agricole, qui entrent dans le cycle de production comme
	 * un approvisionnement ; achats d'études et de prestations au plan général, qui sont des charges
	 * externes (S33-2). 6041 suit 604, et 60117 reste avec 601 dans les deux plans.
	 */
	const ACCOUNTS_AGRICULTURAL_PLAN = [
		['238', ['604', '6094']],
	];

	const ACCOUNTS_GENERAL_PLAN = [
		['242', ['604', '6094']],
	];

	const NOT_CLASSIFIED = TaxReturnLib::BOND_PREMIUM;

	/**
	 * Les comptes non subdivisés dont le bilan ne lit pas la nature : les immobilisations corporelles
	 * tiennent sur une ligne du 2033-A, mais le contrôle `bare` demande la ventilation, que le 2033-C
	 * réclamera par catégorie. Un 106 non subdivisé va en autres réserves, et le même contrôle demande
	 * de le ventiler entre réserve légale, réserves réglementées et autres réserves (S33-11).
	 */
	const BARE = [
		'28' => '030',
		'281' => '030',
		'284' => '030',
		'29' => '030',
		'291' => '030',
		'294' => '030',
		'106' => '132',
	];

	/**
	 * La société déclare son impôt sur les bénéfices en 306 : rien ne bloque (CL-06).
	 */
	const CORPORATE_TAX = [];

	/**
	 * 169, la TVA due, et 199, les comptes courants d'associés débiteurs, se lisent sur les comptes de
	 * leur ligne, d'où leur sens dans PARTS_SENSE.
	 */
	const PARTS = [
		'169' => ['445'],
		'199' => ['455'],
	];

	/**
	 * Les cotisations aux organisations professionnelles (260) restent en autres charges externes avec
	 * le reste de 628 : la case n'est qu'un « dont » d'information. 6284 et 6286 sont des cotisations au
	 * plan agricole, 6284 des frais de recrutement au plan général (S33-7).
	 */
	const PARTS_AGRICULTURAL_PLAN = [
		'260' => ['6281', '6284', '6286'],
	];

	const PARTS_GENERAL_PLAN = [
		'260' => ['6281'],
	];

	const PARTS_SENSE = [
		'169' => \journal\Operation::CREDIT,
		'199' => \journal\Operation::DEBIT,
	];

	/**
	 * Chaque « dont » avec la ligne dont il n'est qu'une partie. 260 n'en a pas : ses comptes sont en
	 * 242, pas dans la ligne 262 sous laquelle le Cerfa le place. 197 non plus, qui détaille les deux
	 * lignes de créances à la fois.
	 */
	const PART_LINES = [
		'131' => '132',
		'169' => '172',
		'193' => '040',
		'195' => '176',
		'199' => '072',
		'209' => '210',
		'215' => '214',
		'217' => '218',
		'243' => '244',
		'255' => '254',
		'259' => '262',
		'347' => '300',
		'348' => '300',
		'247' => '330',
		'248' => '330',
		'249' => '251',
		'346' => '350',
		'657' => '376',
		'651' => '376',
	];

	/**
	 * Les cases à renseigner, selon la relecture du Cerfa (section 4) : aucun compte ne les isole. Le
	 * dépôt au titre de l'impôt sur le revenu (018) n'a pas d'objet pour une société à l'IS, et la
	 * cotisation personnelle de l'exploitant (380) reste vide à l'IS (Q28).
	 *
	 * La partie B du 2033-B ne demande que ses lignes et les « dont » qui en détaillent une. Le détail des
	 * exonérations de 342, les déductions exceptionnelles de la ligne 350 et la taxation au tonnage n'y sont pas
	 * (décidé le 2026-10-28) : ce sont des tableaux de régimes particuliers, que la structure revendique un
	 * par un, et une case vide y est juste. 346 reste, c'est la créance née du report en arrière de
	 * l'exercice, qui se lit avec 356. 247, 248 et 249 restent aussi : chacun détaille une seule ligne, et le
	 * contrôle des parts le tient. 330 et 350 ne sont pas ici mais pré-calculées depuis les cessions
	 * (DISPOSAL_PRECOMPUTED), leurs « dont » 247, 248 et 346 restant saisis, et 318 depuis le plan des fiches
	 * (EXCESS_REINTEGRATED).
	 *
	 * 982 ter compte des opérations de transfert de déficits, pas un montant : il ne compose aucun calcul.
	 *
	 * Au cadre III du 2033-D, les primes et cotisations facultatives (381) et leurs « dont » (325, 327) restent
	 * vides à l'IS, comme 380 : le deuxième alinéa du I de l'article 154 bis du CGI les réserve aux cotisations
	 * versées « par les personnes mentionnées au 1° » de l'article L. 144-1 du code des assurances, qui adhèrent
	 * pour elles-mêmes à un contrat de groupe, ce qu'une société ne fait pas. La TVA déductible sur biens et services (378)
	 * se saisit (décidé le 2026-10-28), son calcul depuis les déclarations de TVA venant dans un lot à part. Les
	 * prélèvements de l'exploitant ou du dirigeant (399, au prix normal de facturation pour une société de
	 * capitaux selon la notice) et les aides des deux dernières lignes, qu'aucun compte ne distingue, se
	 * saisissent aussi.
	 */
	const TO_FILL = [
		'131', '193', '195', '197', '209', '215', '217', '243', '255', '259', '347', '348',
		'316', '247', '248', '251', '249', '342', '346', '356',
		'982', '982bis', '982ter',
		'378', '399', '398', '397',
		'376', '657', '651', '861',
		'119', '143', '153', '310E', '133', '128', '135',
	];

	/**
	 * Les cases à renseigner qui comptent et ne chiffrent pas : elles se saisissent sans unité.
	 */
	const COUNTS = ['982ter', '376', '657', '651', '861'];

	/**
	 * Les effectifs du 2033-E, saisis : aucun compte ne les porte, et la notice les veut en moyenne des effectifs à
	 * la fin de chaque trimestre.
	 */
	const HEADCOUNTS = ['376', '657', '651', '861'];

	/**
	 * Les déficits restant à reporter au titre de l'exercice précédent (982) sont le total des déficits restant à
	 * reporter (870) de la 2033 déposée pour cet exercice. Sans elle, la case se saisit (CL-03).
	 */
	const DEFICIT_PREVIOUS = '982';
	const DEFICIT_REMAINING = '870';

	/**
	 * Les déficits antérieurs reportables du 2033-B, que le Cerfa ne numérote pas : seule leur part imputée a sa case
	 * (360). Ils ne partent qu'à l'EDI, en JA (Result2033Lib::getDeficitAvailable()).
	 */
	const DEFICIT_AVAILABLE = 'deficit-available';

	/**
	 * Le bénéfice imposable après imputation des déficits, base de l'impôt sur les sociétés (CorporateTaxLib).
	 */
	const PROFIT = '370';

	/**
	 * Le déficit de l'exercice et le total des abattements et exonérations, que reporte la 2065 (Form2065_2026Lib).
	 */
	const LOSS = '372';
	const ALLOWANCES = '342';

	/**
	 * Le 2033-E n'est dû qu'au-delà de ce chiffre d'affaires hors taxes, ramené à douze mois : « Les informations du
	 * formulaire n° 2033-E-SD doivent être fournies lorsque le chiffre d'affaires réalisé par l'entreprise au cours de
	 * l'exercice clos, quelle que soit sa durée et, le cas échéant, ramené à 12 mois, est supérieur à 152 500 € HT »
	 * (notice 2033-NOT-SD 2026). Le chiffre d'affaires est celui du 2033-B, ventes de marchandises et production
	 * vendue.
	 */
	const VALUE_ADDED_THRESHOLD = 152500;

	const TURNOVER = ['210', '214', '218'];

	/**
	 * Les lignes de la valeur ajoutée que des comptes font, selon la notice 2033-NOT-SD : chacune avec les comptes
	 * qu'elle prend et ceux qu'elle en retire. 747 ne compose pas les subventions de 113 (S33-14), et 603 se lit
	 * avec 713 en variation de stocks. Les loyers et redevances (612, 613) sortent des services extérieurs : seuls
	 * ceux d'une location de six mois au plus se déduisent, en 310, et aucun compte ne le dit. 657 sort des autres
	 * charges de gestion, et 757 des autres produits : depuis le règlement ANC 2022-06, ils portent les cessions
	 * d'immobilisations, qui se lisent en plus ou moins-value.
	 *
	 * La production autoconsommée (73) n'entre dans aucune ligne : l'article 1586 sexies du CGI donne une liste
	 * limitative, chaque élément s'y rattache par la norme comptable obligatoire pour l'entreprise
	 * (BOI-CVAE-BASE-20-20 § 1), et le compte 73 n'appartient à aucune de ses catégories, les ventes se lisant aux
	 * comptes 701 à 709 (BOI-CVAE-BASE-20-10 § 20).
	 */
	const VALUE_ADDED = [
		'108' => [['70'], []],
		'118' => [['751'], []],
		'115' => [['752', '753', '754', '756', '758'], []],
		'113' => [['74'], ['747']],
		'121' => [['60'], ['603']],
		'125' => [['61', '62'], ['612', '613']],
		'148' => [['65'], ['655', '657']],
	];

	const VALUE_ADDED_PRODUCTS = ['108', '118', '115', '113'];

	/**
	 * La variation des stocks de la valeur ajoutée est le solde de 603 et 713 ensemble : créditeur en 111,
	 * débiteur en 145.
	 */
	const VALUE_ADDED_STOCKS = ['603', '713'];

	/**
	 * Le produit et la valeur nette des cessions d'immobilisations : 757 et 657 depuis 2025 (règlement ANC 2022-06),
	 * 775 et 675 avant, comme au cadre des cessions (FixedAssetLib::DISPOSAL_ACCOUNTS).
	 */
	const VALUE_ADDED_DISPOSALS = [['757', '775'], ['657', '675']];

	/**
	 * Les cases de la valeur ajoutée qu'aucun compte n'isole, saisies. La part des plus-values qui se rattache à une
	 * activité normale et courante (119) « résulte de l'appréciation de chaque situation de fait », la production
	 * immobilisée ne compte qu'à hauteur des charges déductibles qui l'ont formée (143, et 128 pour ces charges), les
	 * rentrées sur créances amorties (153), les loyers d'une location de six mois au plus (310), les taxes sur le
	 * chiffre d'affaires et les contributions indirectes parmi les impôts (133), et les amortissements des biens
	 * donnés en location (135) ne se distinguent dans aucun compte.
	 *
	 * Elles ne sont pas réclamées, même au-delà du seuil (décidé le 2026-10-28) : chacune décrit une situation que la
	 * plupart des structures n'ont pas, et une case vide y est juste, comme pour les régimes particuliers de la
	 * partie B du 2033-B (TO_FILL). Elles restent saisissables.
	 *
	 * Le Cerfa reprend au 2033-E deux numéros déjà pris, 137 au 2033-A et 310 au 2033-B. Une case se range sous son
	 * numéro dans les mêmes tableaux que les autres feuillets : ces deux-là s'y rangent sous 137E et 310E, que
	 * TaxReturnUi::getCode() imprime sans la lettre.
	 */
	const VALUE_ADDED_TO_FILL = ['119', '143', '153', '310E', '133', '128', '135'];

	const VALUE_ADDED_TOTALS = [
		'106' => ['108' => 1, '118' => 1, '119' => 1],
		'144' => ['115' => 1, '143' => 1, '113' => 1, '111' => 1, '153' => 1],
		'152' => ['121' => 1, '145' => 1, '125' => 1, '310E' => 1, '133' => 1, '148' => 1, '128' => 1, '135' => 1, '150' => 1],
		'137E' => ['106' => 1, '144' => 1, '152' => -1],
	];

	/**
	 * L'impôt sur les sociétés et ses suppléments, déjà en 306, se réintègrent en 324 (CL-06), que la notice
	 * 2033-NOT-SD ouvre « notamment » à l'impôt sur les sociétés. 698 et 699 en restent dehors : la notice
	 * range la créance du report en arrière des déficits dans les déductions de 350, en 346, et 698 ne sert
	 * qu'à l'intégration fiscale. 697 n'est pas au plan comptable du règlement ANC 2022-06, mais 306 le compte
	 * avec les impôts sur les bénéfices : un solde qu'une structure y porterait est déjà soustrait en 306, et
	 * se réintègre comme eux. Les autres impôts non déductibles, comme la taxe sur les véhicules de tourisme,
	 * remplacent le calcul par une saisie.
	 */
	const PRECOMPUTED = [
		'324' => ['695', '696', '697'],
	];

	/**
	 * La TVA collectée du cadre III du 2033-D, pré-calculée depuis les déclarations de l'exercice comme la case GA
	 * de la 2139 (VatLib::getByFinancialYear()), et à renseigner quand elles ne le couvrent pas.
	 */
	const COLLECTED_VAT = '374';

	/**
	 * Les lignes du cadre I du 2033-D, celles de la 2139-E sans la provision de l'article 73 A : le Cerfa 2033 ne lui
	 * donne pas de ligne, toute la classe 14 hors 145 va aux autres provisions réglementées.
	 */
	const PROVISION_CHAPTERS = [
		'regulated' => [ProvisionLib::EXCESS, ProvisionLib::REGULATED],
		'risks' => [ProvisionLib::RISKS],
		'depreciations' => [ProvisionLib::FIXED_ASSETS, ProvisionLib::STOCKS, ProvisionLib::CUSTOMERS, ProvisionLib::OTHERS],
	];

	const FUND = 'fund';

	/**
	 * Les catégories d'immobilisations du 2033-D, cadre I, et les classes de compte des biens qui y vont (S33-13,
	 * D4) : le fonds commercial à part, 2135 et 2145 en installations générales avec 2181, 217 en terrains. Les
	 * immobilisations financières n'ont pas de ligne au 2033-D, aucun amortissement dérogatoire ne les touchant.
	 */
	const CATEGORIES = [
		self::FUND => ['206', '207'],
		ProvisionLib::INTANGIBLE => ['20', '232', '237'],
		ProvisionLib::LAND => ['211', '212', '217'],
		ProvisionLib::BUILDINGS => ['213', '214'],
		ProvisionLib::TECHNICAL => ['215'],
		ProvisionLib::GENERAL => ['2135', '2145', '2181'],
		ProvisionLib::TRANSPORT => ['2182'],
		ProvisionLib::OTHER_TANGIBLE => ['21', '22', '231', '234', '238', '24'],
	];

	const FINANCIAL = 'financial';

	/**
	 * Les catégories du 2033-C, celles du 2033-D (CATEGORIES) et une ligne de plus pour les immobilisations
	 * financières (S33-13), lues sur les mêmes comptes qu'en 040 au 2033-A pour que les deux totaux se répondent, à
	 * l'euro près : chacun additionne ses propres cases arrondies, l'un par ligne du bilan, l'autre par catégorie. Une
	 * immobilisation en cours qu'aucune classe ne range va avec les autres immobilisations corporelles : le cadre I
	 * compte toute la valeur brute de l'actif immobilisé, et aucune de ses lignes ne la laisse de côté.
	 */
	const FIXED_ASSET_CATEGORIES = [
		self::FUND => ['206', '207'],
		ProvisionLib::INTANGIBLE => ['20', '232', '237'],
		ProvisionLib::LAND => ['211', '212', '217'],
		ProvisionLib::BUILDINGS => ['213', '214'],
		ProvisionLib::TECHNICAL => ['215'],
		ProvisionLib::GENERAL => ['2135', '2145', '2181'],
		ProvisionLib::TRANSPORT => ['2182'],
		ProvisionLib::OTHER_TANGIBLE => ['21', '22', '23', '24'],
		self::FINANCIAL => ['26', '27'],
	];

	/**
	 * Le cadre I du 2033-C : par catégorie, la valeur brute au début de l'exercice, les augmentations, les
	 * diminutions et la valeur brute à la fin.
	 */
	const FIXED_ASSETS = [
		self::FUND => ['400', '402', '404', '406'],
		ProvisionLib::INTANGIBLE => ['410', '412', '414', '416'],
		ProvisionLib::LAND => ['420', '422', '424', '426'],
		ProvisionLib::BUILDINGS => ['430', '432', '434', '436'],
		ProvisionLib::TECHNICAL => ['440', '442', '444', '446'],
		ProvisionLib::GENERAL => ['450', '452', '454', '456'],
		ProvisionLib::TRANSPORT => ['460', '462', '464', '466'],
		ProvisionLib::OTHER_TANGIBLE => ['470', '472', '474', '476'],
		self::FINANCIAL => ['480', '482', '484', '486'],
	];

	const FIXED_ASSETS_TOTAL = ['490', '492', '494', '496'];

	/**
	 * Le cadre II du 2033-C : par catégorie, les amortissements au début de l'exercice, les dotations, les
	 * diminutions sur les éléments sortis et les amortissements à la fin. Les immobilisations financières ne
	 * s'amortissent pas et n'y ont pas de ligne.
	 */
	const AMORTIZATIONS = [
		self::FUND => ['495', '497', '498', '499'],
		ProvisionLib::INTANGIBLE => ['500', '502', '504', '506'],
		ProvisionLib::LAND => ['510', '512', '514', '516'],
		ProvisionLib::BUILDINGS => ['520', '522', '524', '526'],
		ProvisionLib::TECHNICAL => ['530', '532', '534', '536'],
		ProvisionLib::GENERAL => ['540', '542', '544', '546'],
		ProvisionLib::TRANSPORT => ['550', '552', '554', '556'],
		ProvisionLib::OTHER_TANGIBLE => ['560', '562', '564', '566'],
	];

	const AMORTIZATIONS_TOTAL = ['570', '572', '574', '576'];

	/**
	 * Le cadre III du 2033-C, colonne par colonne : les totaux des lignes de cession, les régularisations et le
	 * total général. Les colonnes à 19 % et à 15 % restent vides, avec la case des plus-values à 19 % (579) : la
	 * notice 2033 les réserve aux titres de fonds communs de placement à risques, de sociétés de capital-risque et de
	 * sociétés à prépondérance immobilière cotées, que le 2033-C de Ouvretaferme ne distingue pas.
	 */
	const DISPOSAL_TOTALS = [
		'gross' => '578',
		'amortization' => '580',
		'residual' => '582',
		'price' => '584',
		'short' => '586',
		'long19' => '581',
		'long15' => '587',
		'long0' => '589',
	];

	const DISPOSAL_ADJUSTMENTS = ['short' => '590', 'long19' => '583', 'long15' => '594', 'long0' => '595'];

	const DISPOSAL_GRAND_TOTALS = ['short' => '596', 'long19' => '585', 'long15' => '597', 'long0' => '599'];

	/**
	 * Les cases du 2033-F, le nombre d'associés puis leurs parts, par nature et au total. Le Cerfa réemploie 905 pour
	 * le nombre de filiales du 2033-G : ces cases n'entrent donc pas dans les cases calculées.
	 */
	const CAPITAL = [
		Associate::LEGAL => ['901', '902'],
		Associate::NATURAL => ['903', '904'],
		ShareLib::TOTAL => ['905', '906'],
	];

	/**
	 * Les titres de participation, seuls à sortir du court terme à l'IS quand ils sont détenus depuis deux ans au moins
	 * (article 219 du CGI, I, a quinquies), et la quote-part de frais et charges de 12 % du montant brut de leurs
	 * plus-values, que le même alinéa garde au résultat et qui se réintègre en 330.
	 */
	const PARTICIPATION = '261';

	const PARTICIPATION_SHARE = 0.12;

	/**
	 * Les renvois du 2033-A que fait le 2033-C : le coût des immobilisations acquises ou créées, et le prix de cession
	 * des immobilisations cédées (584).
	 */
	const ACQUIRED = '182';

	const DISPOSED = '184';

	/**
	 * Les prêts (274) et les dépôts et cautionnements (275), qui augmentent le cadre I sans être des immobilisations
	 * acquises ou créées : 182 ne les compte pas.
	 */
	const ACQUIRED_EXCLUDED = ['274', \account\AccountSetting::DEPOSIT_CLASS];

	/**
	 * Les divers à réintégrer (330) et à déduire (350), pré-calculés depuis les cessions de l'exercice comme FP et FR
	 * à la 2139 (FixedAsset2033Lib::getPrecomputed()). Une structure qui en a d'autres remplace le calcul.
	 */
	const DISPOSAL_PRECOMPUTED = ['330', '350'];

	/**
	 * Les amortissements excédentaires (318), pré-calculés depuis le plan des fiches comme FN à la 2139
	 * (FixedAsset2033Lib::getPrecomputed()). Une structure qui en a d'autres, comme la part des amortissements d'un
	 * véhicule de tourisme au-delà de son plafond, remplace le calcul.
	 */
	const EXCESS_REINTEGRATED = '318';

	/**
	 * Le libellé que l'EDI-TDFC transmet pour la ligne pré-calculée du cadre C du 2033-D, que la structure n'a pas
	 * écrit (Result2033Lib::LINES). Le dépôt se forme hors de toute page, et c'est le texte remis à l'administration,
	 * pas un texte d'écran : il reste en français, comme le Cerfa.
	 */
	const EDI_DEPRECIATION_LABEL = 'Part non déductible des dépréciations d\'immobilisations';

	const CREDIT = [
		'012', '016', '030', '042', '052', '062', '066', '070', '074', '082', '086', '094',
		'120', '124', '126', '130', '131', '132', '134', '137', '140', '154', '156', '164', '166', '169', '172', '173', '174', '175', '195',
		'209', '210', '214', '215', '217', '218', '222', '224', '226', '230', '280', '290',
	];

	const TOTALS = [
		'044' => ['010' => 1, '014' => 1, '028' => 1, '040' => 1],
		'048' => ['012' => 1, '016' => 1, '030' => 1, '042' => 1],
		'096' => ['050' => 1, '060' => 1, '064' => 1, '068' => 1, '072' => 1, '080' => 1, '084' => 1, '092' => 1],
		'098' => ['052' => 1, '062' => 1, '066' => 1, '070' => 1, '074' => 1, '082' => 1, '086' => 1, '094' => 1],
		'110' => ['044' => 1, '096' => 1],
		'112' => ['048' => 1, '098' => 1],
		'232' => ['210' => 1, '214' => 1, '218' => 1, '222' => 1, '224' => 1, '226' => 1, '230' => 1],
		'264' => ['234' => 1, '236' => 1, '238' => 1, '240' => 1, '242' => 1, '244' => 1, '250' => 1, '252' => 1, '254' => 1, '256' => 1, '262' => 1],
		'270' => ['232' => 1, '264' => -1],
		'310' => ['270' => 1, '280' => 1, '290' => 1, '294' => -1, '300' => -1, '306' => -1],
		// Le résultat de l'exercice est celui du 2033-B, jamais lu dans un compte 12 (R9)
		'136' => ['310' => 1],
		'142' => ['120' => 1, '124' => 1, '126' => 1, '130' => 1, '132' => 1, '134' => 1, '136' => 1, '137' => 1, '140' => 1],
		'176' => ['156' => 1, '164' => 1, '166' => 1, '172' => 1, '173' => 1, '175' => 1, '174' => 1],
		'180' => ['142' => 1, '154' => 1, '176' => 1],
	];

	const DEPRECIATIONS = [
		'010' => '012', '014' => '016', '028' => '030', '040' => '042', '044' => '048',
		'050' => '052', '060' => '062', '064' => '066', '068' => '070', '072' => '074', '080' => '082', '084' => '086', '092' => '094',
		'096' => '098', '110' => '112',
	];

	const TOTAL_ASSETS = '110';
	const TOTAL_LIABILITIES = '180';

	const LIAISON_CASE = '156';

	const CUSTOMERS = '068';

	// La version 4 précède l'ancienne adresse du cadre A, que la lecture de sa photo laisse vide : elle part sans AK
	const EDI_PHOTO_VERSIONS = [4, 5];

	const EDI_DECLARATION = Form2065_2026Lib::class;
	const EDI_HEAD_OFFICE_KEY = ['2065', Form2065_2026Lib::EDI_HEAD_OFFICE];
	const EDI_OLD_ADDRESS_KEY = ['2065', Form2065_2026Lib::EDI_OLD_ADDRESS];

	/**
	 * L'EDI-TDFC des tableaux 2033-A à 2033-G (dictionnaire des données 2026, fixture dictionnaire2065-2033.tsv). Les
	 * clés sont les numéros du Cerfa, `<ligne>-net` pour la colonne nette du 2033-A, et un nom pour les lignes de
	 * tableau du 2033-C, du 2033-D, du 2033-F et du 2033-G, que le Cerfa ne numérote pas. Le 2033-B2, le 2033-C2 et
	 * le 2033-D2 ne diffèrent des trois premiers que par leur case néant : seuls ceux-ci partent.
	 */
	const EDI_CODES = [
		'2033A' => [
			'010' => ['AA', 'MOA', 15162],
			'012' => ['BA', 'MOA', 15177],
			'010-net' => ['CA', 'MOA', 15192],
			'014' => ['AB', 'MOA', 15163],
			'016' => ['BB', 'MOA', 15178],
			'014-net' => ['CB', 'MOA', 15193],
			'028' => ['AC', 'MOA', 15164],
			'030' => ['BC', 'MOA', 15179],
			'028-net' => ['CC', 'MOA', 15194],
			'040' => ['AD', 'MOA', 15165],
			'042' => ['BD', 'MOA', 15180],
			'040-net' => ['CD', 'MOA', 15195],
			'044' => ['AE', 'MOA', 15166],
			'048' => ['BE', 'MOA', 15181],
			'044-net' => ['CE', 'MOA', 15196],
			'050' => ['AF', 'MOA', 15167],
			'052' => ['BF', 'MOA', 15182],
			'050-net' => ['CF', 'MOA', 15197],
			'060' => ['AG', 'MOA', 15168],
			'062' => ['BG', 'MOA', 15183],
			'060-net' => ['CG', 'MOA', 15198],
			'064' => ['AH', 'MOA', 15169],
			'066' => ['BH', 'MOA', 15184],
			'064-net' => ['CH', 'MOA', 15199],
			'068' => ['AJ', 'MOA', 15170],
			'070' => ['BJ', 'MOA', 15185],
			'068-net' => ['CJ', 'MOA', 15200],
			'072' => ['AK', 'MOA', 15171],
			'074' => ['BK', 'MOA', 15186],
			'072-net' => ['CK', 'MOA', 15201],
			'092' => ['AP', 'MOA', 15174],
			'094' => ['BP', 'MOA', 15189],
			'092-net' => ['CP', 'MOA', 15204],
			'080' => ['AL', 'MOA', 15172],
			'082' => ['BL', 'MOA', 15187],
			'080-net' => ['CL', 'MOA', 15202],
			'084' => ['AM', 'MOA', 15173],
			'086' => ['BM', 'MOA', 15188],
			'084-net' => ['CM', 'MOA', 15203],
			'096' => ['AQ', 'MOA', 15175],
			'098' => ['BQ', 'MOA', 15190],
			'096-net' => ['CQ', 'MOA', 15205],
			'110' => ['AR', 'MOA', 15176],
			'112' => ['BR', 'MOA', 15191],
			'110-net' => ['CR', 'MOA', 15206],
			'120' => ['FA', 'MOA', 15209],
			'124' => ['FB', 'MOA', 15210],
			'126' => ['FC', 'MOA', 15211],
			'130' => ['FD', 'MOA', 15212],
			'132' => ['FE', 'MOA', 15213],
			'134' => ['FF', 'MOA', 15214],
			'136' => ['FG', 'MOA', 15215],
			'137' => ['AS', 'MOA', 15233],
			'140' => ['FH', 'MOA', 15216],
			'142' => ['FJ', 'MOA', 15217],
			'154' => ['FK', 'MOA', 15218],
			'156' => ['FL', 'MOA', 15219],
			'164' => ['FM', 'MOA', 15220],
			'166' => ['FN', 'MOA', 15221],
			'172' => ['AU', 'MOA', 15235],
			'173' => ['EE', 'MOA', 15208],
			'175' => ['FP', 'MOA', 15222],
			'174' => ['FQ', 'MOA', 15223],
			'176' => ['FR', 'MOA', 15224],
			'180' => ['FS', 'MOA', 15225],
			'131' => ['EB', 'MOA', 15207],
			'193' => ['HA', 'MOA', 15226],
			'195' => ['JA', 'MOA', 15229],
			'197' => ['HB', 'MOA', 15227],
			'169' => ['AT', 'MOA', 15234],
			'199' => ['HC', 'MOA', 15228],
			'182' => ['JB', 'MOA', 15230],
			'184' => ['JC', 'MOA', 15231],
		],
		'2033B' => [
			'210' => ['BA', 'MOA', 15252],
			'214' => ['BB', 'MOA', 15253],
			'218' => ['BC', 'MOA', 15254],
			'222' => ['BD', 'MOA', 15255],
			'224' => ['BE', 'MOA', 15256],
			'226' => ['BF', 'MOA', 15257],
			'230' => ['BG', 'MOA', 15258],
			'232' => ['BH', 'MOA', 15259],
			'234' => ['BJ', 'MOA', 15260],
			'236' => ['BK', 'MOA', 15261],
			'238' => ['BL', 'MOA', 15262],
			'240' => ['BM', 'MOA', 15263],
			'242' => ['BN', 'MOA', 15264],
			'244' => ['BP', 'MOA', 15265],
			'250' => ['BQ', 'MOA', 15266],
			'252' => ['BR', 'MOA', 15267],
			'254' => ['BS', 'MOA', 15268],
			'256' => ['BT', 'MOA', 15269],
			'262' => ['BU', 'MOA', 15270],
			'264' => ['BV', 'MOA', 15271],
			'270' => ['BW', 'MOA', 15272],
			'280' => ['BX', 'MOA', 15273],
			'290' => ['BY', 'MOA', 15274],
			'294' => ['BZ', 'MOA', 15275],
			'300' => ['CA', 'MOA', 15276],
			'306' => ['CB', 'MOA', 15277],
			'310' => ['CC', 'MOA', 15278],
			'312' => ['CD', 'MOA', 15279],
			'314' => ['ED', 'MOA', 15288],
			'322' => ['CG', 'MOA', 15282],
			'352' => ['CM', 'MOA', 15285],
			'354' => ['EM', 'MOA', 15291],
			self::DEFICIT_AVAILABLE => ['JA', 'MOA', 15301],
			'360' => ['EP', 'MOA', 15292],
			'370' => ['CR', 'MOA', 15287],
			'372' => ['ER', 'MOA', 15293],
			'260' => ['AV', 'MOA', 15251],
			'209' => ['AA', 'MOA', 15236],
			'215' => ['AB', 'MOA', 15237],
			'217' => ['AC', 'MOA', 15238],
			'243' => ['AP', 'MOA', 15248],
			'255' => ['CK', 'MOA', 15320],
			'259' => ['AU', 'MOA', 15250],
			'347' => ['AK', 'MOA', 15245],
			'348' => ['AL', 'MOA', 15246],
			'316' => ['CE', 'MOA', 15280],
			'318' => ['CF', 'MOA', 15281],
			'324' => ['CH', 'MOA', 15283],
			'330' => ['CJ', 'MOA', 15284],
			'247' => ['FK', 'MOA', 15297],
			'248' => ['FJ', 'MOA', 15296],
			'251' => ['AE', 'MOA', 15240],
			'249' => ['AD', 'MOA', 15239],
			'342' => ['EK', 'MOA', 15289],
			'346' => ['FL', 'MOA', 15298],
			'350' => ['EL', 'MOA', 15290],
			'356' => ['CN', 'MOA', 15286],
		],
		'2033C' => [
			'400' => ['AA', 'MOA', 15409],
			'402' => ['BA', 'MOA', 15419],
			'404' => ['CA', 'MOA', 15429],
			'406' => ['DA', 'MOA', 15439],
			'410' => ['AB', 'MOA', 15410],
			'412' => ['BB', 'MOA', 15420],
			'414' => ['CB', 'MOA', 15430],
			'416' => ['DB', 'MOA', 15440],
			'420' => ['AC', 'MOA', 15411],
			'422' => ['BC', 'MOA', 15421],
			'424' => ['CC', 'MOA', 15431],
			'426' => ['DC', 'MOA', 15441],
			'430' => ['AD', 'MOA', 15412],
			'432' => ['BD', 'MOA', 15422],
			'434' => ['CD', 'MOA', 15432],
			'436' => ['DD', 'MOA', 15442],
			'440' => ['AE', 'MOA', 15413],
			'442' => ['BE', 'MOA', 15423],
			'444' => ['CE', 'MOA', 15433],
			'446' => ['DE', 'MOA', 15443],
			'450' => ['AF', 'MOA', 15414],
			'452' => ['BF', 'MOA', 15424],
			'454' => ['CF', 'MOA', 15434],
			'456' => ['DF', 'MOA', 15444],
			'460' => ['AG', 'MOA', 15415],
			'462' => ['BG', 'MOA', 15425],
			'464' => ['CG', 'MOA', 15435],
			'466' => ['DG', 'MOA', 15445],
			'470' => ['AH', 'MOA', 15416],
			'472' => ['BH', 'MOA', 15426],
			'474' => ['CH', 'MOA', 15436],
			'476' => ['DH', 'MOA', 15446],
			'480' => ['AJ', 'MOA', 15417],
			'482' => ['BJ', 'MOA', 15427],
			'484' => ['CJ', 'MOA', 15437],
			'486' => ['DJ', 'MOA', 15447],
			'490' => ['AK', 'MOA', 15418],
			'492' => ['BK', 'MOA', 15428],
			'494' => ['CK', 'MOA', 15438],
			'496' => ['DK', 'MOA', 15448],
			'495' => ['AL', 'MOA', 15518],
			'497' => ['AM', 'MOA', 15519],
			'498' => ['AN', 'MOA', 15520],
			'499' => ['AP', 'MOA', 15521],
			'500' => ['FA', 'MOA', 15459],
			'502' => ['GA', 'MOA', 15467],
			'504' => ['HA', 'MOA', 15475],
			'506' => ['JA', 'MOA', 15483],
			'510' => ['FB', 'MOA', 15460],
			'512' => ['GB', 'MOA', 15468],
			'514' => ['HB', 'MOA', 15476],
			'516' => ['JB', 'MOA', 15484],
			'520' => ['FC', 'MOA', 15461],
			'522' => ['GC', 'MOA', 15469],
			'524' => ['HC', 'MOA', 15477],
			'526' => ['JC', 'MOA', 15485],
			'530' => ['FD', 'MOA', 15462],
			'532' => ['GD', 'MOA', 15470],
			'534' => ['HD', 'MOA', 15478],
			'536' => ['JD', 'MOA', 15486],
			'540' => ['FE', 'MOA', 15463],
			'542' => ['GE', 'MOA', 15471],
			'544' => ['HE', 'MOA', 15479],
			'546' => ['JE', 'MOA', 15487],
			'550' => ['FF', 'MOA', 15464],
			'552' => ['GF', 'MOA', 15472],
			'554' => ['HF', 'MOA', 15480],
			'556' => ['JF', 'MOA', 15488],
			'560' => ['FG', 'MOA', 15465],
			'562' => ['GG', 'MOA', 15473],
			'564' => ['HG', 'MOA', 15481],
			'566' => ['JG', 'MOA', 15489],
			'570' => ['FH', 'MOA', 15466],
			'572' => ['GH', 'MOA', 15474],
			'574' => ['HH', 'MOA', 15482],
			'576' => ['JH', 'MOA', 15490],
			'disposal-description' => ['KA', 'FTX', 15491, 1],
			'disposal-gross' => ['LA', 'MOA', 15492],
			'disposal-amortization' => ['MA', 'MOA', 15494],
			'disposal-residual' => ['NA', 'MOA', 15496],
			'disposal-price' => ['PA', 'MOA', 15498],
			'disposal-short' => ['QA', 'MOA', 15500],
			'disposal-long19' => ['UA', 'MOA', 15514],
			'disposal-long15' => ['SA', 'MOA', 15506],
			'disposal-long0' => ['TA', 'MOA', 15510],
			'578' => ['LL', 'MOA', 15493],
			'580' => ['ML', 'MOA', 15495],
			'582' => ['NL', 'MOA', 15497],
			'584' => ['PL', 'MOA', 15499],
			'586' => ['QL', 'MOA', 15501],
			'581' => ['UL', 'MOA', 15515],
			'587' => ['SL', 'MOA', 15507],
			'589' => ['TL', 'MOA', 15511],
			'590' => ['QM', 'MOA', 15502],
			'583' => ['UM', 'MOA', 15516],
			'594' => ['SM', 'MOA', 15508],
			'595' => ['TM', 'MOA', 15512],
			'596' => ['QN', 'MOA', 15503],
			'585' => ['UN', 'MOA', 15517],
			'597' => ['SN', 'MOA', 15509],
			'599' => ['TN', 'MOA', 15513],
		],
		'2033D' => [
			'600' => ['AA', 'MOA', 15634],
			'602' => ['BA', 'MOA', 15651],
			'604' => ['CA', 'MOA', 15660],
			'606' => ['DA', 'MOA', 15669],
			'610' => ['AB', 'MOA', 15635],
			'612' => ['BB', 'MOA', 15652],
			'614' => ['CB', 'MOA', 15661],
			'616' => ['DB', 'MOA', 15670],
			'620' => ['AC', 'MOA', 15636],
			'622' => ['BC', 'MOA', 15653],
			'624' => ['CC', 'MOA', 15662],
			'626' => ['DC', 'MOA', 15671],
			'630' => ['AD', 'MOA', 15637],
			'632' => ['BD', 'MOA', 15654],
			'634' => ['CD', 'MOA', 15663],
			'636' => ['DD', 'MOA', 15672],
			'640' => ['AE', 'MOA', 15638],
			'642' => ['BE', 'MOA', 15655],
			'644' => ['CE', 'MOA', 15664],
			'646' => ['DE', 'MOA', 15673],
			'650' => ['AF', 'MOA', 15639],
			'652' => ['BF', 'MOA', 15656],
			'654' => ['CF', 'MOA', 15665],
			'656' => ['DF', 'MOA', 15674],
			'660' => ['AG', 'MOA', 15640],
			'662' => ['BG', 'MOA', 15657],
			'664' => ['CG', 'MOA', 15666],
			'666' => ['DG', 'MOA', 15675],
			'680' => ['AH', 'MOA', 15641],
			'682' => ['BH', 'MOA', 15658],
			'684' => ['CH', 'MOA', 15667],
			'686' => ['DH', 'MOA', 15676],
			'681' => ['AY', 'MOA', 15709],
			'683' => ['AZ', 'MOA', 15710],
			'700' => ['EA', 'MOA', 15678],
			'705' => ['FA', 'MOA', 15686],
			'710' => ['EB', 'MOA', 15679],
			'715' => ['FB', 'MOA', 15687],
			'720' => ['EC', 'MOA', 15680],
			'725' => ['FC', 'MOA', 15688],
			'730' => ['ED', 'MOA', 15681],
			'735' => ['FD', 'MOA', 15689],
			'740' => ['EE', 'MOA', 15682],
			'745' => ['FE', 'MOA', 15690],
			'750' => ['EF', 'MOA', 15683],
			'755' => ['FF', 'MOA', 15691],
			'760' => ['EG', 'MOA', 15684],
			'765' => ['FG', 'MOA', 15692],
			'770' => ['EH', 'MOA', 15685],
			'775' => ['FH', 'MOA', 15693],
			'provision-label' => ['GJ', 'FTX', 15694, 1],
			'provision-value' => ['HJ', 'MOA', 15697],
			'780' => ['HH', 'MOA', 15696],
			'982' => ['PG', 'MOA', 15701],
			'982bis' => ['AL', 'MOA', 15707],
			'982ter' => ['AM', 'QTY', 15708],
			'983' => ['PH', 'MOA', 15702],
			'984' => ['PJ', 'MOA', 15703],
			'860' => ['MG', 'MOA', 15698],
			'870' => ['MH', 'MOA', 15699],
			'374' => ['AS', 'MOA', 15648],
			'378' => ['AT', 'MOA', 15649],
			'399' => ['AU', 'MOA', 15650],
			'398' => ['AJ', 'MOA', 15642],
			'397' => ['AK', 'MOA', 15643],
		],
		'2033E' => [
			'108' => ['AJ', 'MOA', 15824],
			'118' => ['EN', 'MOA', 15804],
			'106' => ['AF', 'MOA', 15822],
			'115' => ['EL', 'MOA', 15802],
			'113' => ['EF', 'MOA', 15801],
			'111' => ['AK', 'MOA', 15825],
			'144' => ['AN', 'MOA', 15828],
			'121' => ['AL', 'MOA', 15826],
			'145' => ['AM', 'MOA', 15827],
			'125' => ['FE', 'MOA', 15806],
			'148' => ['FK', 'MOA', 15809],
			'150' => ['FM', 'MOA', 15810],
			'152' => ['AP', 'MOA', 15829],
			'119' => ['EP', 'MOA', 15805],
			'143' => ['EE', 'MOA', 15800],
			'153' => ['GD', 'MOA', 15815],
			'133' => ['FH', 'MOA', 15807],
			'128' => ['GC', 'MOA', 15814],
			'135' => ['FN', 'MOA', 15811],
			'310E' => ['FJ', 'MOA', 15808],
			'137E' => ['GA', 'MOA', 15812],
			'376' => ['AA', 'QTY', 15795],
			'657' => ['AB', 'QTY', 15796],
			'651' => ['AC', 'QTY', 15797],
			'861' => ['AD', 'QTY', 15798],
		],
		'2033F' => [
			'901' => ['GT', 'QTY', 15859],
			'902' => ['GU', 'QTY', 15860],
			'903' => ['GV', 'QTY', 15861],
			'904' => ['GW', 'QTY', 15862],
			'905' => ['GX', 'QTY', 15863],
			'906' => ['GY', 'QTY', 15864],
			'legal-associate' => ['GA', 'NAD', 15846],
			'legal-shares' => ['GD', 'QTY', 15856],
			'legal-capitalShare' => ['GR', 'PCD', 15857],
			'natural-associate' => ['BA', 'NAD', 15831],
			'natural-shares' => ['BD', 'QTY', 15840],
			'natural-capitalShare' => ['BR', 'PCD', 15845],
			'natural-birthDate' => ['BE', 'DTM', 15841, '102'],
			'natural-birthPlace' => ['BG', 'NAD', 15842],
		],
		'2033G' => [
			'subsidiary-count' => ['GT', 'QTY', 15877],
			'subsidiary' => ['GA', 'NAD', 15865],
			'subsidiary-share' => ['GR', 'PCD', 15875],
		],
	];

	const EDI_LINES = [
		'2033C' => ['KA', 'LA', 'MA', 'NA', 'PA', 'QA', 'UA', 'SA', 'TA'],
		'2033D' => ['GJ', 'HJ'],
		'2033F' => ['GA', 'GD', 'GR', 'BA', 'BD', 'BR', 'BE', 'BG'],
		'2033G' => ['GA', 'GR'],
	];

	const EDI_EMPTY_CODES = [
		'2033A' => 'JD',
		'2033B' => 'JB',
		'2033C' => 'RQ',
		'2033D' => 'PF',
		'2033E' => 'DB',
		'2033F' => 'GS',
		'2033G' => 'GS',
	];


	const EDI_IGNORED = [
		'2033B' => [
			TaxReturnLib::ANCILLARY_RESULT => 'la 2033 porte toute la comptabilité, activité annexe comprise, et ne la déclare pas à part',
			CorporateTaxLib::PAID => 'les acomptes d\'impôt sur les sociétés vont au relevé de solde, qu\'aucune donnée de la 2033 ni de la 2065 ne porte',
			CorporateTaxLib::CREDITS => 'les crédits d\'impôt vont au relevé de solde, qu\'aucune donnée de la 2033 ni de la 2065 ne porte',
		],
		'2033G' => [
			'subsidiary-shares' => 'le dictionnaire du 2033-G ne porte pas le nombre de parts d\'une filiale',
		],
	];

	/**
	 * Le cadre I du 2033-D, ligne par ligne, puis son total : le début de l'exercice, les dotations, les reprises et la
	 * fin. La ligne de la provision de l'article 73 A n'a pas de case au 2033-D (PROVISION_CHAPTERS).
	 */
	const EDI_PROVISION_CASES = [
		ProvisionLib::EXCESS => ['600', '602', '604', '606'],
		ProvisionLib::REGULATED => ['610', '612', '614', '616'],
		ProvisionLib::RISKS => ['620', '622', '624', '626'],
		ProvisionLib::FIXED_ASSETS => ['630', '632', '634', '636'],
		ProvisionLib::STOCKS => ['640', '642', '644', '646'],
		ProvisionLib::CUSTOMERS => ['650', '652', '654', '656'],
		ProvisionLib::OTHERS => ['660', '662', '664', '666'],
	];

	const EDI_PROVISION_TOTAL = ['680', '682', '684', '686'];

	const EDI_PROVISION_COLUMNS = ['start', 'dotation', 'recovery', 'end'];

	/**
	 * Les amortissements dérogatoires du cadre I du 2033-D, par catégorie (CATEGORIES), puis leur total : la dotation,
	 * puis la reprise.
	 */
	const EDI_EXCESS_CASES = [
		self::FUND => ['681', '683'],
		ProvisionLib::INTANGIBLE => ['700', '705'],
		ProvisionLib::LAND => ['710', '715'],
		ProvisionLib::BUILDINGS => ['720', '725'],
		ProvisionLib::TECHNICAL => ['730', '735'],
		ProvisionLib::GENERAL => ['740', '745'],
		ProvisionLib::TRANSPORT => ['750', '755'],
		ProvisionLib::OTHER_TANGIBLE => ['760', '765'],
	];

	const EDI_EXCESS_TOTAL = ['770', '775'];

	const EDI_EXCESS_COLUMNS = ['dotation', 'recovery'];

	/**
	 * La 2065 et la 2065 bis, puis les tableaux de l'annexe. Une case à renseigner vaut ce qui y est saisi, comme à
	 * l'affichage (TaxReturnLib::refreshEntries2033()). Le 2033-F et le 2033-G ne se servent que par une société : une
	 * entreprise individuelle ne les dépose pas, même néant.
	 */
	public static function getEdiValues(array $taxReturnData): array {

		$cases = array_replace(
			$taxReturnData['taxReturn']['cases'],
			array_map(fn(array $case) => $case['value'], $taxReturnData['toFill']),
			$taxReturnData['fixedAssets2033']['assets']['cases'],
			$taxReturnData['fixedAssets2033']['amortizations']['cases'],
			$taxReturnData['fixedAssets2033']['disposals']['cases'],
			self::getEdiProvisions($taxReturnData['provisions'], $taxReturnData['excess'])
		);

		foreach($taxReturnData['taxReturn']['net'] as $code => $value) {
			$cases[$code.'-net'] = $value;
		}

		$cases[self::DEFICIT_AVAILABLE] = Result2033Lib::getDeficitAvailable($cases);

		$values = Form2065_2026Lib::getEdiValues($taxReturnData['form2065'], $taxReturnData['legalCategory'], $taxReturnData['cAssociate'], $taxReturnData['identity']['endDate']);

		foreach(['2033A', '2033B', '2033C', '2033D', '2033E'] as $form) {

			foreach(self::EDI_CODES[$form] as $key => [$code]) {

				if(in_array($code, self::EDI_LINES[$form] ?? [], TRUE) === FALSE) {
					$values[$form][$key] = $cases[$key];
				}

			}

		}

		$disposals = $taxReturnData['fixedAssets2033']['disposals']['disposals'];

		$values['2033C']['disposal-description'] = array_column($disposals, 'description');

		foreach(array_keys(self::DISPOSAL_TOTALS) as $column) {
			$values['2033C']['disposal-'.$column] = array_map(fn(array $disposal) => $disposal['cases'][$column], $disposals);
		}

		$provisions = $taxReturnData['lines'][Result2033Lib::PROVISIONS];

		$values['2033D']['provision-label'] = array_map(fn(array $line) => $line['label'] ?? self::EDI_DEPRECIATION_LABEL, $provisions);
		$values['2033D']['provision-value'] = array_column($provisions, 'value');

		if($taxReturnData['isCompany']) {
			$values['2033F'] = self::getEdiCapital($taxReturnData['capital'], self::CAPITAL);
			$values['2033G'] = self::getEdiSubsidiaries($taxReturnData['cSubsidiary']);
		}

		return $values;

	}

	private static function getEdiProvisions(array $provisions, array $excess): array {

		$cases = [];

		foreach(self::EDI_PROVISION_CASES as $line => $codes) {
			$cases += self::getEdiColumns($codes, self::EDI_PROVISION_COLUMNS, $provisions['lines'][$line]['cases']);
		}

		$cases += self::getEdiColumns(self::EDI_PROVISION_TOTAL, self::EDI_PROVISION_COLUMNS, $provisions['total']);

		foreach(self::EDI_EXCESS_CASES as $category => $codes) {
			$cases += self::getEdiColumns($codes, self::EDI_EXCESS_COLUMNS, $excess['categories'][$category]['cases']);
		}

		$cases += self::getEdiColumns(self::EDI_EXCESS_TOTAL, self::EDI_EXCESS_COLUMNS, $excess['total']);

		return $cases;

	}

	private static function getEdiColumns(array $codes, array $columns, array $values): array {
		return array_combine($codes, array_map(fn(string $column) => $values[$column], $columns));
	}

}
?>
