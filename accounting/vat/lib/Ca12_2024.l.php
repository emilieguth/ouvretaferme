<?php
namespace vat;

/**
 * Formulaire 3517-S-SD CA12/CA12E (n°11417*26), millésime 2024 — régime simplifié de déclaration.
 *
 * Les formules sont transcrites de la notice 3517-S-NOT-SD (n°51306#17). Chaque case dérivée porte
 * en commentaire le numéro de ligne du CERFA dont elle vient.
 *
 * Millésime = année de l'exercice déclaré, pas année de publication : ce formulaire porte « à
 * renvoyer au plus tard le 5 mai 2025 (clôture au 31/12/2024) », il couvre donc l'exercice 2024.
 */
class Ca12_2024Lib extends CerfaLib {

	public static function getType(): string {
		return Declaration::CA12;
	}

	public static function getYear(): int {
		return 2024;
	}

	/**
	 * Taux de TVA → ligne du cadre I. Le 2,1 % métropolitain relève de la ligne 09, qui regroupe les
	 * opérations imposables à un taux particulier, comme le 1,75 % des DOM (CGI, art. 296 bis), que
	 * la notice y renvoie. Le 8,5 % et le 2,1 % des DOM (CGI, art. 296) ont leurs lignes 07 et 08.
	 *
	 * ⚠️ Les cases des DOM viennent de la notice 51306#17 et du formulaire de 2025 : celui de 2024
	 * n'a pas été retrouvé.
	 *
	 * Sans grille propre, la Guyane et Mayotte (CGI, art. 294) n'ont aucun taux à déclarer, un
	 * territoire d'outre-mer dont le régime n'est pas lu non plus, et une structure sans zone n'en a pas
	 * de connu : une écriture taxée y garde sa ligne métropolitaine plutôt que de sortir de la
	 * déclaration.
	 */
	public static function getTaxRates(?string $vatZone): array {

		return match($vatZone) {
			\product\ProductSetting::VAT_ZONE_DOM => [
				'8.5' => '0201', // ligne 07
				'2.1' => '0100', // ligne 08
				'1.75' => '0950', // ligne 09
			],
			\product\ProductSetting::VAT_ZONE_FR,
			\product\ProductSetting::VAT_ZONE_DOM_EXEMPT,
			\product\ProductSetting::VAT_ZONE_FR_UNKNOWN,
			\product\ProductSetting::VAT_ZONE_BE,
			NULL => [
				'20' => '0207', // ligne 5A
				'5.5' => '0105', // ligne 06
				'10' => '0151', // ligne 6C
				'2.1' => '0950', // ligne 09
			],
		};

	}

	/**
	 * Ligne 16 : total de la taxe due, lignes 5A à 13.
	 */
	const GROSS_TAX_FIELDS = [
		'0207', '0208', '0105', '0151', // France métropolitaine
		'0201', '0100', // DOM
		'0950', '0152', '0900', // autres taux
		'0030', '0040', '0044', // autoliquidation
		'0970', '0980', '0981', // cessions d'immobilisations, livraisons à soi-même, autres
	];

	/** Ligne 33, plafond de l'imputation du crédit d'accise. */
	const EXCISE_IMPUTATION_LIMIT_FIELD = '33-number';

	/** Ligne 55, total des taxes assimilées du cadre IV. */
	const ASSIMILATED_TAXES_FIELD = '55-number';

	/**
	 * Cadre VII, remboursement demandé (d). Le maximum est le solde excédentaire de la ligne 35, et non la
	 * case c : celle-ci ne compte le crédit qu'au-delà du minimum, que l'événement de la demande lève, et la
	 * demande doit rester ouverte pour qu'on puisse le déclarer.
	 */
	const REFUND_REQUESTED_FIELD = 'reimburse-d';
	const REFUND_MAXIMUM_FIELD = '0020';

	/** Cadre VII, excédent de versement (b). */
	const REFUND_EXCESS_FIELD = 'reimburse-b';

	/** Ligne 24, crédit reporté par la déclaration précédente. */
	const PREVIOUS_CREDIT_FIELD = '0058';

	/**
	 * Cadre IV : cases dont le montant vaut base × taux (en %).
	 */
	const ANNEX_RATES = [
		'4215' => 5, // ligne 36 - cession de droits audiovisuels sportifs
		'4330' => 1.8025, // ligne 38A - vidéogrammes
		'4331' => 15, // ligne 38B
		'4229' => 5.15, // ligne 42 - contenus audiovisuels à la demande
		'4228' => 15, // ligne 43
		'4298' => 5.15, // ligne 43A - publicité sur contenus audiovisuels à la demande
		'4299' => 15, // ligne 43B
		'4217' => 0.75, // ligne 46 - formation réparation automobile
		'4213' => 1, // ligne 47 - dépenses de publicité
		// Taux fixé par l'article 235 ter XB du CGI : 8 % au 13/08/2026
		'4334' => 8, // ligne 4N - réductions de capital
		'4268' => 11, // ligne 67 - métaux précieux
		'4270' => 6, // ligne 68 - bijoux et objets d'art
		'4269' => 0.5, // ligne 69 - CRDS métaux précieux
		'4271' => 0.5, // ligne 70 - CRDS bijoux
		'4256' => 20.2, // ligne 71 - paris hippiques État
		'4259' => 6.9, // ligne 72 - paris hippiques sécurité sociale
		'4255' => 12, // ligne 73 - paris hippiques depuis l'étranger
		'4336' => 20.2, // ligne 73A - paris hippiques sur épreuves passées
		'4309' => 33.7, // ligne 76A - paris sportifs en ligne, État
		'4311' => 10.6, // ligne 78A - paris sportifs en ligne, ANS
		'4306' => 27.9, // ligne 76B - paris sportifs en réseau physique, État
		'4308' => 6.6, // ligne 78B - paris sportifs en réseau physique, ANS
		'4258' => 1.8, // ligne 79 - jeux de cercle en ligne, État
		'4337' => 15, // ligne 80A - publicités des opérateurs de jeux
	];

	/**
	 * Cadre IV : cases dont le montant vaut quantité × tarif unitaire.
	 */
	const ANNEX_UNIT_PRICES = [
		'4206' => 14.89, // ligne 44 - actes d'huissier
		'4250' => 125, // ligne 64 - agrément alimentation animale
	];

	/**
	 * Ligne 89 - tarif de la contribution sur les boissons non alcooliques applicable à ce
	 * millésime, en euros par hectolitre. Le 11417*26 l'imprime encore, sur la ligne elle-même. Le
	 * II 1° de l'article 1613 quater le fixe sans l'indexer ; il est déclaré par millésime pour qu'un
	 * changement de la loi ne recalcule pas une déclaration passée.
	 */
	const NON_ALCOHOLIC_BEVERAGE_PRICE = 0.54;

	/**
	 * Cadre IV : toutes les cases de montant, sommées ligne 55.
	 */
	const ANNEX_TAX_FIELDS = [
		'4215', '4220', '4330', '4331', '4229', '4228', '4298', '4299', '4206', '4315', '4314',
		'4324', '4325', '4217', '4213', '4238', '4236', '4239', '4326', '4334', '4253', '4254',
		'4247', '4248', '4249', '4250', '4273', '4274', '4321', '4268', '4270', '4269', '4271',
		'4303', '4323', '4313', '4335', '4256', '4259', '4255', '4336', '4266', '4267', '4309',
		'4310', '4311', '4306', '4307', '4308', '4258', '4261', '4337', '4291', '4294', '4296',
		'4295', '4293', '4301', '4322',
	];

	const EXCISES = [
		['electricite', 'X1', 'Y1'],
		['electricite-majoration', 'M1', 'M4'],
		['gaz', 'X2', 'Y2'],
		['gaz-majoration', 'M2', 'M5'],
		['charbon', 'X3', 'Y3'],
		['charbon-majoration', 'M3', 'M6'],
		['others', 'XA', 'YA'],
	];

	/**
	 * Repère de chaque case pré-remplie sur le 3517-S : numéro de ligne et libellé.
	 */
	const COLLECTED_LINES = [
		'0037' => ['01', "Achats en franchise"],
		'0032' => ['02', "Exportations hors UE"],
		'0033' => ['03', "Autres opérations non imposables"],
		'0034' => ['04', "Livraisons intracommunautaires"],
		'0207' => ['5A', "Taux normal 20 %"],
		'0105' => ['06', "Taux réduit 5,5 %"],
		'0151' => ['6C', "Taux réduit 10 %"],
		'0950' => ['09', "Opérations imposables à un taux particulier"],
		'0044' => ['AC', "Achats de prestations de services auprès d'un assujetti non établi en France"],
		'0970' => ['11', "Cessions d'immobilisations"],
		'0980' => ['12', "Livraisons à soi-même"],
		'0703' => ['23', "TVA déductible sur immobilisations"],
		'0702' => ['20', "Déductions sur factures"],
		'0059' => ['25', "Omissions ou compléments de déductions"],
		'0058' => ['24', "Crédit antérieur non imputé et non remboursé"],
	];

	protected static function defineComputedFields(): array {

		return array_merge(
			[
				// Cadres I à III
				'16-number', '19-number', '22-number', '26-number', '8900', '0705',
				'0018', 'deposit[total][paid]', 'deposit[total][not-paid]',
				'33-number', '34-number', '0020',
				// Cadres V et VI
				'49-number', '8003', '8901', '55-number', '9992', '57-number',
				'Y1', 'M4', 'Y2', 'M5', 'Y3', 'M6', 'YA', 'total', 'X4', 'Y4', 'Z4',
				'8103', '8113', '8123', 'excise-over-imputation',
				// Cadre VII
				'reimburse-a', 'reimburse-b', 'reimburse-c', 'reimburse-e', '8002',
				// Cadre IV
				'total-taxes-assimilees', '4321', 'p4-total', 'p4-A', '4315', '4301', '4303', '4291', '4293', '4296',
			],
			array_keys(static::ANNEX_RATES),
			array_keys(static::ANNEX_UNIT_PRICES)
		);

	}

	protected static function collect(array $context, int $precision): array {

		$values = [];

		// Cadre I - opérations non taxées
		$values['0037'] = round(self::raw($context, 'dutyFreePurchase'), $precision); // ligne 01
		$values['0032'] = round(self::raw($context, 'exportations'), $precision); // ligne 02
		$values['0033'] = round(self::raw($context, 'otherNonTaxable'), $precision); // ligne 03
		$values['0034'] = round(self::raw($context, 'intracom'), $precision); // ligne 04

		// Cadre I - opérations taxées. Le 3517-S n'a aucune ligne pour les acquisitions
		// intracommunautaires de biens — la notice n'en ouvre pas plus la ligne 13, dont elle ferme
		// la liste — parce que le régime simplifié n'est pas censé les connaître. Elles rejoignent
		// donc la ligne du taux, base ET taxe : la notice y demande de « ventiler par taux les
		// opérations imposables et d'appliquer à chaque base le taux correspondant », une taxe sans
		// sa base y serait donc incohérente. C'est aussi le traitement de la CA3, moins son cadre A.
		//
		// La déclaration reste irrégulière tant que le régime n'a pas changé : VatUi le signale à
		// l'écran de contrôle et avant la comptabilisation (VatLib::hasIntracomGoodsIncompatibility).
		//
		// Les prestations, elles, ont la ligne AC et n'ont rien à faire ici.
		$selfAssessed = [];

		foreach(static::getTaxRates($context['vatZone']) as $vatRate => $field) {
			$selfAssessed[$field] = [
				'base' => self::intracomBaseAtRate($context, 'goods', $vatRate),
				'tax' => self::intracomTaxAtRate($context, 'goods', $vatRate),
			];
			$values[$field.'-base'] = round(
				self::base($context, $vatRate, $precision)
				- self::assetDisposalBaseAtRate($context, $vatRate)
				- self::assetWithdrawalJournalBaseAtRate($context, $vatRate)
				- self::selfConsumptionBaseAtRate($context, $vatRate)
				+ $selfAssessed[$field]['base'],
				$precision
			);
			$values[$field] = round(
				self::accountTaxUnder($context, \account\AccountSetting::VAT_SELL_CLASS_PREFIX, [], $precision, $vatRate)
				+ $selfAssessed[$field]['tax']
				- self::assetDisposalTaxAtRate($context, $vatRate) // isolée ligne 11
				- self::assetWithdrawalJournalTaxAtRate($context, $vatRate) // isolée ligne 12
				- self::selfConsumptionTaxAtRate($context, $vatRate), // isolée ligne 12
				$precision
			);
		}

		// Des avoirs qui dépassent les ventes d'un taux : la taxe des ventes va en ligne 25, et la ligne garde la taxe des
		// acquisitions intracommunautaires avec sa base, seul endroit du 3517-S où elle paraît. Le 3517-S n'a pas de ligne
		// pour la base des avoirs, qui sort de la déclaration
		[$values] = self::carryCreditNotes($values, $context['vatZone'], $precision, $selfAssessed);

		// Ligne AC - achats de prestations de services auprès d'un assujetti non établi en France
		$values['0044-base'] = round(self::intracomBase($context, 'services'), $precision);
		$values['0044'] = round(self::intracomTax($context, 'services'), $precision);

		// Ligne 11 - cessions d'immobilisations : celles du journal, et l'apport en société de la fiche seule
		// d'un exercice au livre des recettes (décision 14), qu'aucune ligne de taux ne compte
		$values['0970-base'] = round(self::assetDisposalBase($context) + self::assetInKindSheetBase($context, \asset\Asset::CONTRIBUTION), $precision);
		$values['0970'] = round(self::assetDisposalTax($context) + self::assetInKindSheetTax($context, \asset\Asset::CONTRIBUTION), $precision);

		// Ligne 12 - livraisons à soi-même : le retrait d'un bien dans le patrimoine privé, au journal ou
		// sur la fiche seule d'un exercice au livre des recettes, et l'autoconsommation taxée. Un
		// préremplissage, la saisie le remplace.
		$values['0980-base'] = round(self::assetWithdrawalBase($context) + self::selfConsumptionBase($context), $precision);
		$values['0980'] = round(self::assetWithdrawalTax($context) + self::selfConsumptionTax($context), $precision);

		// Ligne 18 - TVA antérieurement déduite à reverser
		$values['0600'] = self::vatReversal($context, $precision);

		// Ligne AD - sommes à ajouter : la TVA des ventes omises qu'une correction de cahier écrit dans la période. Un
		// préremplissage, la saisie le remplace, la case portant aussi d'autres régularisations
		$values['0602'] = round($context['cashLedgerSaleTax'], $precision);

		// Ligne 23 - TVA déductible sur immobilisations
		$values['0703'] = self::deductibleTaxUnder($context, \account\AccountSetting::VAT_ASSET_CLASS, [], $precision);

		// Ligne 20 - déductions sur factures : tout le reste de la TVA déductible, TVA
		// intracommunautaire comprise. Les deux lignes partitionnent la classe 4456, sous-comptes
		// compris.
		$values['0702'] = self::deductibleTaxUnder(
			$context,
			\account\AccountSetting::VAT_BUY_CLASS_PREFIX,
			[\account\AccountSetting::VAT_ASSET_CLASS],
			$precision
		);

		// Ligne 25 - omissions de déduction : la TVA déductible des écritures rattrapées, encore dans son délai, et la
		// taxe des avoirs qui dépassent les ventes d'un taux
		$values['0059'] = round(self::caughtUpDeductible($context, $precision) + $values['0059-credit-notes'], $precision);

		// Ligne 24 - crédit antérieur non imputé et non remboursé
		$values['0058'] = round($context['previousCredit'] ?? 0, $precision);

		return $values;

	}

	protected static function derive(array $values, array $context, int $precision): array {

		$derived = static::deriveAnnex($values, $precision);
		$derived += static::deriveExcises($values + $derived, $precision);

		$all = array_replace($values, $derived);

		// Ligne 16 - total de la taxe due
		$derived['16-number'] = self::sum($all, static::GROSS_TAX_FIELDS, $precision);

		// Ligne 19 - total de la TVA brute due
		$derived['19-number'] = round(
			$derived['16-number'] + self::sum($all, ['0983', '0600', '0602'], $precision),
			$precision
		);

		// Ligne 22 - total des déductions sur autres biens et services
		$derived['22-number'] = self::sum($all, ['0702', '0704'], $precision);

		// Ligne 26 - total de la TVA déductible
		$derived['26-number'] = round(
			$derived['22-number'] + self::sum($all, ['0703', '0058', '0059', '0603'], $precision),
			$precision
		);

		// Lignes 28 et 29 - TVA due ou crédit, exclusifs l'un de l'autre
		$balance = round($derived['19-number'] - $derived['26-number'], $precision);
		$derived['8900'] = max(0.0, $balance);
		$derived['0705'] = max(0.0, -$balance);

		// Ligne 30 - acomptes payés et restant dus
		$deposits = $values['deposit'] ?? [];
		$derived['deposit[total][paid]'] = round(
			(float)($deposits[0]['paid'] ?? 0) + (float)($deposits[1]['paid'] ?? 0),
			$precision
		);
		$derived['deposit[total][not-paid]'] = round(
			(float)($deposits[0]['not-paid'] ?? 0) + (float)($deposits[1]['not-paid'] ?? 0),
			$precision
		);
		$derived['0018'] = round($derived['deposit[total][paid]'] + $derived['deposit[total][not-paid]'], $precision);

		// Lignes 33 et 34 - solde dû ou excédent de versement
		$net = round($derived['8900'] - ($derived['0705'] + $derived['0018']), $precision);
		$derived['33-number'] = max(0.0, $net);
		$derived['34-number'] = max(0.0, round($derived['0018'] - $derived['8900'], $precision));

		// Ligne 35 - solde excédentaire : lignes 29 + 34
		$derived['0020'] = round($derived['0705'] + $derived['34-number'], $precision);

		// Cadre VII - demande de remboursement
		$derived['reimburse-a'] = static::deriveRefundableCredit($derived['0705'], $context); // ligne 29
		$derived['reimburse-b'] = $derived['34-number']; // ligne 34
		$derived['reimburse-c'] = round($derived['reimburse-a'] + $derived['reimburse-b'], $precision);
		$derived['reimburse-e'] = round(
			max(0.0, $derived['reimburse-c'] - self::get($all, 'reimburse-d')),
			$precision
		);
		$derived['8002'] = self::get($all, 'reimburse-d'); // ligne 50

		// Ligne 49 - report du solde excédentaire
		$derived['49-number'] = $derived['0020'];

		// Ligne 51 - crédit à reporter, après remboursement demandé et imputation sur les acomptes
		$derived['8003'] = round(
			max(0.0, $derived['49-number'] - $derived['8002'] - self::get($all, '8004')),
			$precision
		);

		// Ligne 54 - TVA nette due
		$derived['8901'] = round(max(0.0, $derived['33-number'] - self::get($derived, '8103')), $precision);

		// Ligne 55 - taxes assimilées
		$derived['55-number'] = $derived['total-taxes-assimilees'];

		// Ligne 56 - total à payer
		$derived['9992'] = round(
			$derived['8901'] + $derived['55-number'] + $derived['8123'],
			$precision
		);

		// Ligne 57 - base de calcul des acomptes de l'exercice suivant
		$derived['57-number'] = round(
			max(0.0, $derived['16-number'] - ($derived['22-number'] + self::get($all, '0970') + self::get($all, '0980'))),
			$precision
		);

		// Calculé en dernier : le plafond est la ligne 33, qui vient d'être servie
		$derived['excise-over-imputation'] = static::deriveExciseOverImputation($derived, $precision);

		return $derived;

	}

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

		// Ligne 89 - boissons non alcooliques, tarif à l'hectolitre
		$derived['4296'] = round(self::get($values, '4296-number') * static::NON_ALCOHOLIC_BEVERAGE_PRICE, $precision);

		// Ligne 66A - produits phytopharmaceutiques, deux taux
		$derived['4321'] = round(
			self::get($values, '4321-a') * 0.9 / 100 + self::get($values, '4321-b') * 0.1 / 100,
			$precision
		);

		// Ligne 44A - contribution sur la rente infra-marginale
		$p4 = round(
			self::get($values, 'p4-a') - self::get($values, 'p4-b') - self::get($values, 'p4-c'),
			$precision
		);
		$derived['p4-total'] = max(0.0, $p4);
		$derived['p4-A'] = max(0.0, round($derived['p4-total'] + self::get($values, 'p4-regularisation'), $precision));
		$derived['4315'] = $derived['p4-A'];

		// Ligne 70A - taxe annuelle sur les véhicules lourds
		$derived['4303'] = self::sum(
			$values,
			['4303-1a-tax', '4303-1b-tax', '4303-2a-tax', '4303-2b-tax', '4303-3-tax'],
			$precision
		);

		// Lignes 84 et 92 - montants ventilés par collectivité puis totalisés
		$derived['4291'] = self::sumIndexed($values, '4291-amount', $precision);
		$derived['4293'] = self::sumIndexed($values, '4293-amount', $precision);

		// Ligne 93 - taxe sur certains services numériques
		$derived['4301'] = self::sum($values, ['4301-a', '4301-b'], $precision);

		$derived['total-taxes-assimilees'] = self::sum(
			array_replace($values, $derived),
			static::ANNEX_TAX_FIELDS,
			$precision
		);

		return $derived;

	}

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
		$derived['8113'] = $derived['Y4'];
		$derived['8123'] = $derived['Z4'];

		return $derived;

	}

}
?>
