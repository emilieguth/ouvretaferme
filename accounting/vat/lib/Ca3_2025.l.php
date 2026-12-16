<?php
namespace vat;

/**
 * Formulaire 3310-CA3-SD (n°10963*30) et son annexe 3310-A-SD (n°10960*35), millésime 2025.
 *
 * Les formules sont transcrites de la notice 3310-NOT-CA3-SD (n°50449#28). Chaque case dérivée porte
 * en commentaire le numéro de ligne du CERFA dont elle vient.
 */
class Ca3_2025Lib extends CerfaLib {

	public static function getType(): string {
		return Declaration::CA3;
	}

	public static function getYear(): int {
		return 2025;
	}

	/**
	 * Taux de TVA → ligne du cadre B. Le 2,1 % métropolitain relève de la ligne T6 (et non T4, qui
	 * est le 2,1 % corse), celui des DOM de la ligne 11 (CGI, art. 296), et le 1,75 % des ventes
	 * d'animaux de boucherie à des non-assujettis (CGI, art. 296 bis) de la ligne T1.
	 *
	 * Sans grille propre, la Guyane et Mayotte (CGI, art. 294) n'ont aucun taux à déclarer, un
	 * territoire d'outre-mer dont le régime n'est pas lu non plus, et une structure sans zone n'en a pas
	 * de connu : une écriture taxée y garde sa ligne métropolitaine plutôt que de sortir de la
	 * déclaration.
	 */
	public static function getTaxRates(?string $vatZone): array {

		return match($vatZone) {
			\product\ProductSetting::VAT_ZONE_DOM => [
				'8.5' => '0201', // ligne 10
				'2.1' => '0100', // ligne 11
				'1.75' => '1120', // ligne T1
			],
			\product\ProductSetting::VAT_ZONE_FR,
			\product\ProductSetting::VAT_ZONE_DOM_EXEMPT,
			\product\ProductSetting::VAT_ZONE_FR_UNKNOWN,
			\product\ProductSetting::VAT_ZONE_BE,
			NULL => [
				'20' => '0207', // ligne 08
				'5.5' => '0105', // ligne 09
				'10' => '0151', // ligne 9B
				'2.1' => '1010', // ligne T6
			],
		};

	}

	const SALES_FIELD = '0979';

	const UNLINED_FIELDS = [
		'unlined-disposal' => 'disposal',
		'unlined-in-kind' => 'in-kind',
		'unlined-intracom' => 'intracom',
	];

	const UNLINED_RATE_FIELD = 'unlined-rate';

	/**
	 * Ligne 16 : total de la TVA brute due, lignes 08 à 5B — les lignes 15 (0600) et 5B (0602) en
	 * font partie.
	 */
	const GROSS_TAX_FIELDS = [
		'0207', '0105', '0151', // France métropolitaine
		'0201', '0100', // DOM
		'1120', '1110', '1090', '1081', '1050', '1040', '1010', '0990', '0900', // taux particuliers
		'0208', '0152', // produits pétroliers
		'0210', '0211', '0212', '0213', '0214', '0215', // importations
		'0600', '0602', // lignes 15 et 5B
	];

	/**
	 * Ligne 23 : total de la TVA déductible, lignes 19 à 2C.
	 */
	const DEDUCTIBLE_FIELDS = ['0703', '0702', '0059', '8001', '0603'];

	/** Ligne TD, plafond de l'imputation du crédit d'accise. */
	const EXCISE_IMPUTATION_LIMIT_FIELD = '8900';

	/** Ligne 29, total des taxes assimilées reporté de l'annexe. */
	const ASSIMILATED_TAXES_FIELD = '9979';

	/** Lignes 26 et 25, remboursement demandé sur le 3519 et crédit de TVA. */
	const REFUND_REQUESTED_FIELD = '8002';
	const REFUND_MAXIMUM_FIELD = '0705';

	/** Ligne 27, crédit reporté sur la déclaration suivante. */
	const CARRIED_CREDIT_FIELD = '8003';

	/** Ligne 22, crédit reporté par la déclaration précédente. */
	const PREVIOUS_CREDIT_FIELD = '8001';

	const EDI_REFUND_FORM = CerfaLib::REFUND_3519;
	const EDI_REFUND_CODES = ['8002' => 'DN'];

	/**
	 * Annexe 3310-A : cases dont le montant vaut base × taux (en %).
	 */
	const ANNEX_RATES = [
		'4213' => 1, // ligne 47 - dépenses de publicité
		'4215' => 5, // ligne 48 - cession de droits audiovisuels sportifs
		// Taux fixé par l'article 235 ter XB du CGI : 8 % au 13/08/2026
		'4334' => 8, // ligne 51 - réductions de capital
		'4330' => 1.8025, // ligne 58A - vidéogrammes
		'4331' => 15, // ligne 58B
		'4229' => 5.15, // ligne 59 - services de contenus audiovisuels à la demande
		'4228' => 15, // ligne 60
		'4298' => 5.15, // ligne 60A - publicité sur contenus audiovisuels à la demande
		'4299' => 15, // ligne 60B
		'4217' => 0.75, // ligne 68 - formation réparation automobile
		'4252' => 0.0642, // ligne 83 - fonds de soutien collectivités
		'4268' => 11, // ligne 91 - métaux précieux
		'4270' => 6, // ligne 92 - bijoux et objets d'art
		'4269' => 0.5, // ligne 93 - CRDS métaux précieux
		'4271' => 0.5, // ligne 94 - CRDS bijoux
		'4256' => 20.2, // ligne 96 - paris hippiques État
		'4259' => 6.9, // ligne 97 - paris hippiques sécurité sociale
		'4255' => 12, // ligne 98 - paris hippiques depuis l'étranger
		'4336' => 20.2, // ligne 98A - paris hippiques sur épreuves passées
		'4309' => 33.7, // ligne 101A - paris sportifs en ligne, État
		'4311' => 10.6, // ligne 103A - paris sportifs en ligne, ANS
		'4306' => 27.9, // ligne 101B - paris sportifs en réseau physique, État
		'4308' => 6.6, // ligne 103B - paris sportifs en réseau physique, ANS
		'4258' => 1.8, // ligne 104 - jeux de cercle en ligne, État
		'4312' => 5.1, // ligne 107A - jeux Française des jeux, ANS
		'4337' => 15, // ligne 107D - publicités des opérateurs de jeux
		'4283' => 11.2, // ligne 111 - CSG machines à sous
		'4284' => 13.7, // ligne 112 - CSG gains machines à sous
		'4285' => 3, // ligne 113 - CRDS produit des jeux
	];

	/**
	 * Annexe 3310-A : cases dont le montant vaut quantité × tarif unitaire.
	 */
	const ANNEX_UNIT_PRICES = [
		'4206' => 14.89, // ligne 64 - actes d'huissier
		'4250' => 125, // ligne 88 - agrément alimentation animale
	];

	/**
	 * Ligne 125 - tarif de la contribution sur les boissons non alcooliques applicable à ce
	 * millésime, en euros par hectolitre. L'annexe 10960*35 l'imprime encore, sur la ligne
	 * elle-même. Le II 1° de l'article 1613 quater le fixe sans l'indexer ; il est déclaré ici
	 * plutôt qu'en valeur commune pour qu'un changement de la loi ne recalcule pas une déclaration
	 * passée.
	 */
	const NON_ALCOHOLIC_BEVERAGE_PRICE = 0.54;

	/**
	 * Annexe 3310-A : toutes les cases de montant, sommées en ligne 29 (9979).
	 */
	const ANNEX_TAX_FIELDS = [
		'4213', '4215', '4238', '4220', '4334', '4207', '4328', '4329', '4330', '4331', '4332', '4333',
		'4229', '4228', '4298', '4299', '4314', '4315', '4206', '4226', '4324', '4325', '4217', '4239',
		'4326', '4236', '4243', '4244', '4252', '4253', '4254', '4247', '4248', '4249', '4250', '4273',
		'4274', '4321', '4268', '4270', '4269', '4271', '4272', '4256', '4259', '4255', '4336', '4266',
		'4267', '4309', '4310', '4311', '4306', '4307', '4308', '4258', '4261', '4312', '4290', '4304',
		'4337', '4283', '4284', '4285', '4277', '4303', '4323', '4313', '4335', '4291', '4294', '4296',
		'4295', '4293', '4322', '4301', '4300',
	];

	/**
	 * Accises sur les énergies : crédit constaté → crédit imputé → reliquat.
	 * [case du crédit constaté, case du crédit imputé (X), case du reliquat (Y)]
	 */
	const EXCISES = [
		['electricite', 'X1', 'Y1'],
		['electricite-majoration', 'M1', 'M4'],
		['gaz', 'X2', 'Y2'],
		['gaz-majoration', 'M2', 'M5'],
		['charbon', 'X3', 'Y3'],
		['charbon-majoration', 'M3', 'M6'],
		['others', 'XA', 'YA'],
	];

	// B5 et HH, que le report des avoirs en excès ne pose que servies (`collect()`)
	const SERVED_FIELDS = ['0036', '0059-other'];

	/**
	 * Repère de chaque case pré-remplie sur le CERFA : numéro de ligne et libellé.
	 *
	 * Le code de télédéclaration (0207) ne parle pas à l'utilisateur, qui lit le formulaire par ses
	 * numéros de ligne. Ne couvre que les cases collectées, seules susceptibles d'être signalées en
	 * écart avec la comptabilité.
	 */
	const COLLECTED_LINES = [
		'0037' => ['F6', "Achats en franchise"],
		'0032' => ['E1', "Exportations hors UE"],
		'0034' => ['F2', "Livraisons intracommunautaires"],
		'0033' => ['E2', "Autres opérations non imposables"],
		'0039' => ['F8', "Régularisations"],
		'0031' => ['B2', "Acquisitions intracommunautaires"],
		'0044' => ['A3', "Achats de prestations de services auprès d'un assujetti non établi en France"],
		'0979' => ['A1', "Ventes, prestations de services"],
		'0981' => ['A2', "Autres opérations imposables"],
		'0207' => ['08', "Taux normal 20 %"],
		'0105' => ['09', "Taux réduit 5,5 %"],
		'0151' => ['9B', "Taux réduit 10 %"],
		'1010' => ['T6', "France continentale, taux de 2,1 %"],
		'0035' => ['17', "Dont TVA sur acquisitions intracommunautaires"],
		'0703' => ['19', "Biens constituant des immobilisations"],
		'0702' => ['20', "Autres biens et services"],
		'0059' => ['21', "Autre TVA à déduire"],
		'0059-other' => ['21', "Dont régularisation de TVA collectée sur autres produits"],
		'0036' => ['B5', "Régularisations"],
		'8001' => ['22', "Report du crédit de la déclaration précédente"],
	];

	protected static function defineComputedFields(): array {

		return array_merge(
			[
				// Cadre B
				'16-number', '23-number', '0705', '8900',
				// Détermination du montant à payer
				'8003', '8901', '9992', '9979',
				// Accises sur les énergies
				'Y1', 'M4', 'Y2', 'M5', 'Y3', 'M6', 'YA', 'total', 'X4', 'Y4', 'Z4',
				'8103', '8113', '8123', 'excise-over-imputation',
				// Opérations à un taux sans ligne au cadre B
				'unlined-disposal', 'unlined-in-kind', 'unlined-intracom', 'unlined-rate',
				// Annexe
				'total-3310A', '56-b', '56-d', '56-e', '56a-b', '56a-c', '56b-b', '56b-d',
				'65-c', 'p4-total', 'p4-contribution', '4300-c', '4301-excess', '4300-b',
			],
			array_keys(static::ANNEX_RATES),
			array_keys(static::ANNEX_UNIT_PRICES),
			['4328', '4329', '4315', '4226', '4303', '4321', '4244', '4291', '4293', '4296', '4301', '4300']
		);

	}

	protected static function collect(array $context, int $precision): array {

		$values = [];

		// Cadre A - opérations non taxées
		$values['0037'] = round(self::raw($context, 'dutyFreePurchase'), $precision); // F6
		$values['0032'] = round(self::raw($context, 'exportations'), $precision); // E1
		$values['0034'] = round(self::raw($context, 'intracom'), $precision); // F2

		// E2 reçoit aussi les ventes à un taux sans ligne au cadre B, en pratique le 0 % passé en TVA collectée : elles n'ont
		// aucune taxe à liquider, et le contrôle 281 les refuse en A1, qui ne peut pas dépasser le cadre B (R-96)
		$unlinedSales = 0.0;

		foreach(self::getUnlinedRates($context) as $vatRate) {
			$unlinedSales += self::base($context, $vatRate, $precision) - self::assetDisposalBaseAtRate($context, $vatRate) - self::assetWithdrawalJournalBaseAtRate($context, $vatRate) - self::selfConsumptionBaseAtRate($context, $vatRate);
		}

		// Aucun montant négatif ne se déclare (notice, vol. III) : des avoirs qui dépassent les ventes de E2 sur la
		// période passent en valeur absolue en F8, où la notice range les régularisations (R-96)
		$otherNonTaxable = round(self::raw($context, 'otherNonTaxable') + $unlinedSales, $precision);

		// Un net arrondi à zéro par le bas vaut -0, que < 0 laisserait passer en E2
		if($otherNonTaxable <= 0) {
			$values['0033'] = 0.0; // E2
			$values['0039'] = abs($otherNonTaxable); // F8
		} else {
			$values['0033'] = $otherNonTaxable;
			$values['0039'] = 0.0;
		}

		// Cadre A - bases des opérations autoliquidées, qui y sont recensées par nature : acquisition
		// intracommunautaire de biens d'un côté, achat de prestations de l'autre.
		$values['0031'] = round(self::intracomBase($context, 'goods'), $precision); // B2 - acquisitions intracommunautaires
		$values['0044'] = round(self::intracomBase($context, 'services'), $precision); // A3 - prestations art. 283-2

		// Cadre B - bases et taxes par taux.
		//
		// Les opérations autoliquidées y reviennent avec leur base ET leur taxe, alors qu'elles
		// figurent déjà en base au cadre A : le cadre A recense les opérations par nature, le cadre B
		// liquide la taxe par taux. La notice ne laisse pas le choix : « Indiquer, pour chaque taux,
		// la base hors TVA et l'impôt correspondant ». Une ligne dont la taxe ne correspond pas à la
		// base serait donc incohérente.
		$selfAssessed = [];

		foreach(static::getTaxRates($context['vatZone']) as $vatRate => $field) {
			$selfAssessed[$field] = [
				'base' => self::intracomBaseAtRate($context, 'goods', $vatRate) + self::intracomBaseAtRate($context, 'services', $vatRate),
				'tax' => self::intracomTaxAtRate($context, 'goods', $vatRate) + self::intracomTaxAtRate($context, 'services', $vatRate),
			];
			$values[$field.'-base'] = round(
				self::base($context, $vatRate, $precision)
				+ $selfAssessed[$field]['base']
				+ self::assetInKindSheetBaseAtRate($context, $vatRate),
				$precision
			);
			$values[$field] = round(
				self::accountTaxUnder($context, \account\AccountSetting::VAT_SELL_CLASS_PREFIX, [], $precision, $vatRate)
				+ $selfAssessed[$field]['tax']
				+ self::assetInKindSheetTaxAtRate($context, $vatRate),
				$precision
			);
		}

		// Des avoirs qui dépassent les ventes d'un taux : la ligne garde sa seule taxe autoliquidée, acquisitions de biens
		// (B2, rappelées en ligne 17) et prestations de l'article 283, 2 (A3), avec leur base. La taxe des ventes va en
		// ligne 21, et leur base en ligne B5. Le détail HH ne reçoit que la taxe des taux dont la base va en B5 : le
		// contrôle 140 n'accepte HH qu'avec une base B5, et la taxe reportée d'un taux sans base reportée (un 4457 débiteur
		// sur une base positive) reste en ligne 21 seule. B5 et HH ne sont pré-remplies que servies : une B5 saisie pour une
		// autre régularisation n'est pas annotée d'un montant comptable nul. A1 suit les bases après report (contrôle 281),
		// et la base autoliquidée restée dans la ligne en sort par B2 et A3.
		[$values, $baseCarried, $taxCarriedWithBase] = self::carryCreditNotes($values, $context['vatZone'], $precision, $selfAssessed);

		if($baseCarried > 0) {

			$values['0036'] = $baseCarried;

			if($taxCarriedWithBase > 0) {
				$values['0059-other'] = $taxCarriedWithBase;
			}

		}

		// Ligne A2 - autres opérations imposables : une cession d'immobilisation n'est pas une vente,
		// elle relève des opérations réalisées hors de l'activité courante. Elle reste par ailleurs
		// dans la ligne du taux du cadre B, où le cadre A se reventile par taux.
		//
		// Le retrait d'un bien dans le patrimoine privé y va aussi, et sa taxe sur la ligne de son taux : celui
		// du journal y est déjà, avec les ventes, celui de la fiche seule d'un exercice au livre des recettes
		// s'y ajoute ci-dessus, aucune écriture ne le portant. L'apport de la fiche seule de même (décision 14).
		// L'autoconsommation taxée, livraison à soi-même, comme le retrait du journal.
		$values['0981'] = round(
			self::assetDisposalBase($context) + self::assetWithdrawalBase($context) + self::assetInKindSheetBase($context, \asset\Asset::CONTRIBUTION) + self::selfConsumptionBase($context),
			$precision
		);

		// Ligne A1 - ventes et prestations de services : ce que le cadre B liquide, moins ce que le cadre A range ailleurs,
		// cessions et retraits en A2, acquisitions en B2 et A3. Le contrôle 281 exige l'égalité, arrondis compris (R-96).
		// Une opération de A2, B2 ou A3 à un taux sans ligne ferait baisser A1 d'un montant qu'il ne porte pas :
		// deriveUnlined() la signale, et A1 n'est jamais corrigé d'office. B3 et B4, que le contrôle 281 retranche aussi,
		// ne se calculent pas : saisies sans que A1 soit corrigé de leur montant, elles rompent l'égalité et l'envoi se
		// refuse sous EDI_EQUAL
		$values['0979'] = round(
			array_sum(array_map(fn(string $field) => $values[$field.'-base'], static::getTaxRates($context['vatZone']))) - $values['0981'] - $values['0031'] - $values['0044'],
			$precision
		);

		// Ligne 17 - dont TVA sur acquisitions intracommunautaires. La notice la définit comme « la
		// taxe brute correspondant aux acquisitions taxables déclarées ligne B2 » : les prestations
		// de la ligne A3 n'en font donc pas partie.
		$values['0035'] = round(self::intracomTax($context, 'goods'), $precision);

		// Ligne 15 - TVA antérieurement déduite à reverser
		$values['0600'] = self::vatReversal($context, $precision);

		// Ligne 5B - sommes à ajouter : la TVA des ventes omises qu'une correction de cahier écrit dans la période. Un
		// préremplissage, la saisie le remplace, la case portant aussi d'autres régularisations
		$values['0602'] = round($context['cashLedgerSaleTax'], $precision);

		// Ligne 19 - TVA déductible sur immobilisations
		$values['0703'] = self::deductibleTaxUnder($context, \account\AccountSetting::VAT_ASSET_CLASS, [], $precision);

		// Ligne 20 - TVA déductible sur autres biens et services : tout le reste de la TVA
		// déductible, TVA intracommunautaire comprise. Les deux lignes partitionnent la classe 4456,
		// ce qui vaut mieux que de nommer les deux ou trois comptes attendus : un plan qui subdivise
		// sa TVA déductible verrait sinon ces montants disparaître de sa déclaration.
		$values['0702'] = self::deductibleTaxUnder(
			$context,
			\account\AccountSetting::VAT_BUY_CLASS_PREFIX,
			[\account\AccountSetting::VAT_ASSET_CLASS],
			$precision
		);

		// Ligne 21 - omissions de déduction : la TVA déductible des écritures rattrapées, encore dans son délai, et la
		// taxe des avoirs qui dépassent les ventes d'un taux
		$values['0059'] = round(self::caughtUpDeductible($context, $precision) + $values['0059-credit-notes'], $precision);

		// Ligne 22 - report du crédit de la déclaration précédente
		$values['8001'] = round($context['previousCredit'] ?? 0, $precision);

		return $values;

	}

	protected static function derive(array $values, array $context, int $precision): array {

		$derived = static::deriveAnnex($values, $precision);
		$derived += static::deriveExcises($values + $derived, $precision);

		$all = array_replace($values, $derived);

		// Ligne 16 - total de la TVA brute due
		$derived['16-number'] = self::sum($all, static::GROSS_TAX_FIELDS, $precision);

		// Ligne 23 - total de la TVA déductible
		$derived['23-number'] = self::sum($all, static::DEDUCTIBLE_FIELDS, $precision);

		// Lignes 25 et TD - crédit de TVA ou TVA due, exclusifs l'un de l'autre
		$balance = round($derived['16-number'] - $derived['23-number'], $precision);
		$derived['8900'] = max(0.0, $balance);
		$derived['0705'] = max(0.0, -$balance);

		// Ligne 27 - crédit de TVA à reporter sur la prochaine déclaration.
		//
		// Le formulaire et la notice s'en tiennent à « (ligne 25 – ligne 26) » : le crédit transféré à
		// la société tête de groupe (ligne AA) n'en est pas retranché, alors même qu'on pourrait le
		// croire compté deux fois. C'est la formule imprimée qui fait foi, un groupe TVA corrigeant au
		// besoin la case en mode expert.
		$derived['8003'] = round(max(0.0, $derived['0705'] - self::get($all, '8002')), $precision);

		// Ligne 28 - TVA nette due, après imputation du crédit d'accise
		$derived['8901'] = round(max(0.0, $derived['8900'] - self::get($derived, '8103')), $precision);

		// Ligne 32 - total à payer
		$derived['9992'] = round(
			$derived['8901'] + $derived['9979'] + $derived['8123'] - self::get($all, '9991'),
			$precision
		);

		// Calculé en dernier : le plafond est la ligne TD, qui vient d'être servie
		$derived['excise-over-imputation'] = static::deriveExciseOverImputation($derived, $precision);

		$derived += static::deriveUnlined($context, $precision);

		return $derived;

	}

	/**
	 * Taux constatés dans la comptabilité qui n'ont pas de ligne au cadre B.
	 *
	 * @return string[]
	 */
	protected static function getUnlinedRates(array $context): array {

		$vatRates = array_merge(
			array_keys($context['sales']),
			array_keys($context['assetDisposal']['base']),
			array_keys($context['assetWithdrawal']['base']),
			array_keys($context['selfConsumption']['base']),
			array_keys($context['intracom']['base']['goods']),
			array_keys($context['intracom']['base']['services']),
			...array_map(fn(array $byRate) => array_keys($byRate['base']), array_values($context['assetInKindSheet']))
		);

		return array_values(array_diff(array_unique(array_map(strval(...), $vatRates)), array_keys(static::getTaxRates($context['vatZone']))));

	}

	/**
	 * Base, par nature, des opérations des lignes A2, B2 et A3 à un taux sans ligne au cadre B. Aucune ligne ne liquide leur
	 * taxe, et A1 les déduit d'un total qui ne les porte pas : l'écran le dit, et l'envoi aux impôts le refuse (R-96).
	 * Le message cite le taux constaté, sans prescrire le bon : une cession peut être réellement non imposable, et c'est
	 * alors la règle de TVA de l'écriture qui est en cause. Plusieurs taux sans ligne n'en citent que le premier.
	 */
	protected static function deriveUnlined(array $context, int $precision): array {

		$unlined = array_fill_keys(array_keys(static::UNLINED_FIELDS), 0.0);
		$vatRateFound = NULL;

		foreach(self::getUnlinedRates($context) as $vatRate) {

			$byNature = [
				'unlined-disposal' => self::assetDisposalBaseAtRate($context, $vatRate),
				'unlined-in-kind' => self::assetWithdrawalJournalBaseAtRate($context, $vatRate) + self::assetInKindSheetBaseAtRate($context, $vatRate) + self::selfConsumptionBaseAtRate($context, $vatRate),
				'unlined-intracom' => self::intracomBaseAtRate($context, 'goods', $vatRate) + self::intracomBaseAtRate($context, 'services', $vatRate),
			];

			foreach($byNature as $field => $base) {
				$unlined[$field] = round($unlined[$field] + $base, $precision);
			}

			if($vatRateFound === NULL and array_sum($byNature) !== 0.0) {
				$vatRateFound = (float)$vatRate;
			}

		}

		$unlined[static::UNLINED_RATE_FIELD] = $vatRateFound ?? 0.0;

		return $unlined;

	}

	/**
	 * Annexe 3310-A : taxes assimilées, reportées ligne 29 de la CA3.
	 */
	protected static function deriveAnnex(array $values, int $precision): array {

		$derived = [];

		foreach(static::ANNEX_RATES as $field => $rate) {
			$derived[$field] = round(self::get($values, $field.'-base') * $rate / 100, $precision);
		}

		// Les lignes à tarif unitaire portent une quantité, pas une base en euros : leur colonne
		// s'appelle donc `-number`, comme toutes les autres quantités du formulaire
		foreach(static::ANNEX_UNIT_PRICES as $field => $price) {
			$derived[$field] = round(self::get($values, $field.'-number') * $price, $precision);
		}

		// Ligne 125 - la quantité est saisie en hectolitres dans une case dédiée
		$derived['4296'] = round(self::get($values, '4296-number') * static::NON_ALCOHOLIC_BEVERAGE_PRICE, $precision);

		// Ligne 90A - produits phytopharmaceutiques, deux taux
		$derived['4321'] = round(
			self::get($values, '4321-a') * 0.9 / 100 + self::get($values, '4321-b') * 0.1 / 100,
			$precision
		);

		// Ligne 56 - taxe sur l'exploitation des infrastructures de transport de longue distance
		$derived['56-b'] = round(self::get($values, '56-a') * 4.6 / 100, $precision);
		$balance56 = round($derived['56-b'] - self::get($values, '56-c'), $precision);
		$derived['56-d'] = max(0.0, -$balance56); // excédent d'acompte
		$derived['56-e'] = max(0.0, $balance56); // solde restant dû

		// Ligne 56A - acompte de l'année suivante
		$derived['56a-b'] = $derived['56-d'];
		$derived['56a-c'] = $derived['56-e'];
		$derived['4328'] = round(
			max(0.0, self::get($values, '56a-a') - $derived['56a-b'] + $derived['56a-c']),
			$precision
		);

		// Ligne 56B - solde en cas de cessation d'activité
		$derived['56b-b'] = round(self::get($values, '56b-a') * 4.6 / 100, $precision);
		$balance56b = round($derived['56b-b'] - self::get($values, '56b-c'), $precision);
		$derived['56b-d'] = max(0.0, -$balance56b);
		$derived['4329'] = max(0.0, $balance56b);

		// Ligne 62 - contribution sur la rente infra-marginale.
		//
		// Les lignes (a) à (q) sont les marges forfaitaires, une par technologie de production : seules
		// les positives comptent, une technologie déficitaire ne s'imputant pas sur les autres. Les
		// lignes (r) et (s) sont des sommes déductibles — redevances hydrauliques, service public de
		// traitement des déchets — et se retranchent donc du total, elles ne s'y ajoutent pas. Notice
		// 3310-NOT-CA3-SD : « le total est égal à la somme des marges forfaitaires positives […],
		// minorée des sommes déductibles. En tout état de cause, ce total est soit nul soit positif. »
		$marginTotal = 0;
		foreach(range('a', 'q') as $letter) {
			$margin = self::get($values, 'p4'.$letter.'-margin');
			if($margin > 0) {
				$marginTotal += $margin;
			}
		}
		$marginTotal -= self::sum($values, ['p4r-margin', 'p4s-margin'], $precision);

		$derived['p4-total'] = max(0.0, round($marginTotal, $precision));
		$derived['p4-contribution'] = round(
			$derived['p4-total'] - self::get($values, 'p4-deposit') + self::get($values, 'p4-regul'),
			$precision
		);
		$derived['4315'] = max(0.0, $derived['p4-contribution']);

		// Ligne 65 - taxe sur les services de communication électronique : seule la fraction
		// au-delà de 5 millions d'euros est imposable
		$derived['65-c'] = round(
			max(0.0, self::get($values, '65-a') - self::get($values, '65-b') - 5000000),
			$precision
		);
		$derived['4226'] = round($derived['65-c'] * 1.3 / 100, $precision);

		// Ligne 116 - taxe annuelle sur les véhicules lourds
		$derived['4303'] = self::sum(
			$values,
			['4303-1a-tax', '4303-1b-tax', '4303-2a-tax', '4303-2b-tax', '4303-3-tax'],
			$precision
		);

		// Lignes 81, 121 et 128 - montants ventilés par parc éolien, par collectivité et par commune,
		// puis totalisés
		$derived['4244'] = self::sumIndexed($values, '4244-amount', $precision);
		$derived['4291'] = self::sumIndexed($values, '4291-amount', $precision);
		$derived['4293'] = self::sumIndexed($values, '4293-amount', $precision);

		// Ligne 131 - solde de la taxe sur certains services numériques
		$balance131 = round(
			self::get($values, '4301-a') + self::get($values, '4301-b') - self::get($values, '4301-c'),
			$precision
		);
		// Une case d'excédent porte un montant, jamais un nombre négatif : le formulaire ne la sert
		// que dans le cas où l'excédent existe
		$derived['4301'] = max(0.0, $balance131);
		$derived['4301-excess'] = max(0.0, -$balance131);
		$derived['4300-b'] = $derived['4301-excess'];

		// Ligne 133 - acompte de la taxe sur certains services numériques
		$balance133 = round(self::get($values, '4300-a') - $derived['4300-b'], $precision);
		$derived['4300'] = max(0.0, $balance133);
		$derived['4300-c'] = max(0.0, -$balance133);

		// Total de l'annexe, reporté ligne 29
		$derived['total-3310A'] = self::sum(array_replace($values, $derived), static::ANNEX_TAX_FIELDS, $precision);
		$derived['9979'] = $derived['total-3310A'];

		return $derived;

	}

	/**
	 * Cadre des consommateurs d'énergie : régularisation d'accise.
	 */
	protected static function deriveExcises(array $values, int $precision): array {

		$derived = [];

		foreach(static::EXCISES as [$credit, $imputed, $remainder]) {
			$derived[$remainder] = round(
				self::get($values, $credit) - self::get($values, $imputed),
				$precision
			);
		}

		// La ligne TOTAL du cadre totalise ses quatre colonnes, celle des crédits constatés comprise :
		// le formulaire lui ouvre une case, sans lui donner de repère ni de code
		$derived['total'] = self::sum($values, array_column(static::EXCISES, 0), $precision);

		$derived['X4'] = self::sum($values, array_column(static::EXCISES, 1), $precision);
		$derived['Y4'] = self::sum($derived, array_column(static::EXCISES, 2), $precision);
		$derived['Z4'] = self::sum($values, ['Z1', 'M7', 'Z2', 'M8', 'Z3', 'M9', 'ZB'], $precision);

		$derived['8103'] = $derived['X4'];

		// Lignes Y5 et Y6 - le reliquat se reporte sur l'une OU sur l'autre, et ce report vaut
		// demande de remboursement (notice 3310-NOT-CA3-SD). Servir les deux le demanderait deux
		// fois. Y6 ne concerne qu'un membre d'un groupe TVA consolidé : elle reste saisie, comme les
		// autres cases de ce cas (AA, AB), et la servir vide Y5.
		$derived['8113'] = (self::get($values, '8114') > 0) ? 0.0 : $derived['Y4'];

		$derived['8123'] = $derived['Z4'];

		return $derived;

	}

}
?>
