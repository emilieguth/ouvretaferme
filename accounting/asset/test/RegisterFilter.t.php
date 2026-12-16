<?php
namespace asset;

/**
 * Le filtre du registre des amortissements, derrière l'omnibox de la page.
 *
 * Deux fonctions pures sur le tableau déjà construit : `getRegisterCriteria()` relève ce que le
 * registre peut proposer, `applyRegisterFilters()` le restreint.
 *
 * ⚠️ Le filtre s'applique AVANT `getTBody()`, qui recalcule les sous-totaux par compte et le total
 * général à partir du tableau qu'on lui passe. C'est la raison d'être du mode navigation : un
 * masquage en JS laisserait des totaux qui ne correspondent plus aux lignes visibles.
 *
 * Lancement : dev/test package=asset file=RegisterFilter
 */
class RegisterFilterTest extends \account\AccountingTest {

	private function line(array $values = []): array {

		return $values + [
			'id' => 1,
			'accountLabel' => '21540000',
			'accountDescription' => 'Matériel agricole',
			'economicMode' => Asset::LINEAR,
			'grossValueDiminution' => 0,
			'excess' => [
				'startFinancialYearValue' => 0,
				'currentFinancialYearAmortization' => 0,
				'currentFinancialYearRecovery' => 0,
				'endFinancialYearValue' => 0,
			],
			'depreciation' => [
				'startFinancialYearValue' => 0,
				'currentFinancialYearDepreciation' => 0,
				'currentFinancialYearRecovery' => 0,
				'endFinancialYearValue' => 0,
			],
		];

	}

	/**
	 * Rien qui n'ait de matière : un registre ordinaire ne propose ni sortie, ni dérogatoire, ni
	 * dépréciation. Proposer un critère qui ne rendrait jamais rien est un cul-de-sac.
	 */
	public function testPlainRegisterOffersNoState(): void {

		$criteria = AmortizationLib::getRegisterCriteria([
			$this->line(),
			$this->line(['id' => 2, 'accountLabel' => '20100000', 'accountDescription' => 'Frais d\'établissement']),
		]);

		// ⚠️ Des entiers et non des chaînes : PHP canonise une clé de tableau numérique. Sans
		// conséquence ici, aucun numéro de compte du parc ne commence par un zéro, et l'URL comme
		// l'affichage les restituent tels quels.
		$this->assertEquals([20100000, 21540000], array_keys($criteria['account']), 'les comptes, triés');
		$this->assertEquals([Asset::LINEAR], $criteria['mode'], 'le mode, sans doublon');
		$this->assertEquals([], $criteria['state'], 'aucun état à proposer');

	}

	/**
	 * Et il sait les trouver quand elles existent : c'est la contrepartie du test précédent, sans
	 * laquelle « aucun état » ne prouverait rien.
	 */
	public function testStatesAppearWhenThereIsMatter(): void {

		$criteria = AmortizationLib::getRegisterCriteria([
			$this->line(['id' => 1, 'grossValueDiminution' => 4000.0]),
			$this->line(['id' => 2, 'excess' => ['endFinancialYearValue' => 500.0]]),
			$this->line(['id' => 3, 'depreciation' => ['endFinancialYearValue' => 1500.0]]),
		]);

		$this->assertEquals(TRUE, in_array(AmortizationLib::REGISTER_STATE_DISPOSED, $criteria['state']), 'la sortie');
		$this->assertEquals(TRUE, in_array(AmortizationLib::REGISTER_STATE_EXCESS, $criteria['state']), 'le dérogatoire');
		$this->assertEquals(TRUE, in_array(AmortizationLib::REGISTER_STATE_DEPRECIATED, $criteria['state']), 'la dépréciation');

	}

	/**
	 * Un dérogatoire qui bouge dans l'exercice mais se solde à zéro compte quand même : la ligne
	 * porte une dotation et une reprise, elle a bien quelque chose à montrer.
	 */
	public function testExcessMovingWithinTheYearCounts(): void {

		$criteria = AmortizationLib::getRegisterCriteria([
			$this->line(['excess' => [
				'currentFinancialYearAmortization' => 300.0,
				'currentFinancialYearRecovery' => 300.0,
				'endFinancialYearValue' => 0,
			]]),
		]);

		$this->assertEquals([AmortizationLib::REGISTER_STATE_EXCESS], $criteria['state'], '');

	}

	/**
	 * Le repère du champ suit les familles offertes. Il annonçait « compte, mode, état » en dur, sur
	 * un déroulant qui n'a jamais proposé d'état à une structure qui n'en a pas : le lecteur cherche
	 * alors ce qui n'existe pas.
	 */
	public function testPlaceholderFollowsTheOfferedFamilies(): void {

		$plain = AmortizationLib::getRegisterCriteria([$this->line()]);

		$this->assertEquals('Compte, mode...', AmortizationUi::getRegisterPlaceholder($plain), 'sans état à proposer');

		$withState = AmortizationLib::getRegisterCriteria([
			$this->line(['depreciation' => ['endFinancialYearValue' => 1500.0]]),
		]);

		$this->assertEquals('Compte, mode, état...', AmortizationUi::getRegisterPlaceholder($withState), 'et avec');

		$this->assertEquals(NULL, AmortizationUi::getRegisterPlaceholder([]), 'rien à annoncer, rien d\'annoncé');

		$withDate = AmortizationLib::getRegisterCriteria([$this->line(['acquisitionDate' => '2024-03-01'])]);

		$this->assertEquals('Compte, mode, acquisition...', AmortizationUi::getRegisterPlaceholder($withDate), 'la famille des dates s\'annonce aussi');

	}

	/**
	 * L'omnibox propose des choix, elle ne saisit pas de date : la borne se prend donc parmi les
	 * années présentes, sous deux formes. « Avant » ne paraît pas sur la plus ancienne, où il ne
	 * désignerait aucune fiche.
	 */
	public function testAcquisitionBoundsComeFromTheYearsPresent(): void {

		$criteria = AmortizationLib::getRegisterCriteria([
			$this->line(['id' => 1, 'acquisitionDate' => '2024-03-01']),
			$this->line(['id' => 2, 'acquisitionDate' => '2024-08-29']),
			$this->line(['id' => 3, 'acquisitionDate' => '2026-01-15']),
		]);

		$this->assertEquals(['in-2024', 'before-2026', 'in-2026'], $criteria['acquired'], 'deux années, trois bornes');

	}

	/**
	 * Le cas de la question : « acquis avant le 01/01/2025 ».
	 */
	public function testFilterNarrowsByAcquisitionBound(): void {

		$amortizations = [
			$this->line(['id' => 1, 'acquisitionDate' => '2023-11-02']),
			$this->line(['id' => 2, 'acquisitionDate' => '2024-08-29']),
			$this->line(['id' => 3, 'acquisitionDate' => '2025-01-01']),
			$this->line(['id' => 4, 'acquisitionDate' => '2026-06-30']),
		];

		$before = AmortizationLib::applyRegisterFilters($amortizations, ['acquired' => 'before-2025']);
		$this->assertEquals([1, 2], array_column($before, 'id'), 'ce qui précède la borne, la borne exclue');

		$in = AmortizationLib::applyRegisterFilters($amortizations, ['acquired' => 'in-2024']);
		$this->assertEquals([2], array_column($in, 'id'), 'une année précise');

		$withAccount = AmortizationLib::applyRegisterFilters($amortizations, ['acquired' => 'before-2025', 'account' => '21540000']);
		$this->assertEquals([1, 2], array_column($withAccount, 'id'), 'la borne se cumule aux autres critères');

	}

	/**
	 * Une fiche reprise d'un ancien logiciel peut n'avoir aucune date d'acquisition. Elle ne propose
	 * alors pas de borne, et surtout aucune borne ne la retient : la faire tomber dans « avant »
	 * l'aurait comptée dans un total daté qu'elle ne documente pas.
	 */
	public function testUndatedAssetIsNeitherOfferedNorMatched(): void {

		$amortizations = [
			$this->line(['id' => 1, 'acquisitionDate' => '2024-03-01']),
			$this->line(['id' => 2, 'acquisitionDate' => NULL]),
		];

		$this->assertEquals(['in-2024'], AmortizationLib::getRegisterCriteria($amortizations)['acquired'], 'une seule année proposée');

		$before = AmortizationLib::applyRegisterFilters($amortizations, ['acquired' => 'in-2024']);
		$this->assertEquals([1], array_column($before, 'id'), 'la fiche sans date reste dehors');

	}

	public function testFilterNarrowsByAccountModeAndState(): void {

		$amortizations = [
			$this->line(['id' => 1]),
			$this->line(['id' => 2, 'accountLabel' => '20100000']),
			$this->line(['id' => 3, 'economicMode' => Asset::WITHOUT]),
			$this->line(['id' => 4, 'depreciation' => ['endFinancialYearValue' => 1500.0]]),
		];

		$byAccount = AmortizationLib::applyRegisterFilters($amortizations, ['account' => '20100000']);
		$this->assertEquals([2], array_column($byAccount, 'id'), 'par compte');

		$byMode = AmortizationLib::applyRegisterFilters($amortizations, ['mode' => Asset::WITHOUT]);
		$this->assertEquals([3], array_column($byMode, 'id'), 'par mode');

		$byState = AmortizationLib::applyRegisterFilters($amortizations, ['state' => AmortizationLib::REGISTER_STATE_DEPRECIATED]);
		$this->assertEquals([4], array_column($byState, 'id'), 'par état');

		$both = AmortizationLib::applyRegisterFilters($amortizations, ['account' => '21540000', 'mode' => Asset::LINEAR]);
		$this->assertEquals([1, 4], array_column($both, 'id'), 'deux critères se cumulent');

	}

	/**
	 * Sans critère, le registre passe tel quel : c'est le cas de loin le plus fréquent, et une copie
	 * filtrée y coûterait pour rien.
	 */
	public function testNoFilterReturnsEverything(): void {

		$amortizations = [$this->line(['id' => 1]), $this->line(['id' => 2])];

		$this->assertEquals($amortizations, AmortizationLib::applyRegisterFilters($amortizations, []), '');

	}

	/**
	 * Les lignes de sous-total n'ont pas d'id : elles sont reconstruites par `getTBody()` à partir
	 * du tableau filtré, et les laisser passer les compterait deux fois.
	 */
	public function testTotalLinesAreDropped(): void {

		$amortizations = [
			$this->line(['id' => 1]),
			$this->line(['id' => '', 'accountDescription' => '']),
		];

		$filtered = AmortizationLib::applyRegisterFilters($amortizations, ['mode' => Asset::LINEAR]);

		$this->assertEquals([1], array_column($filtered, 'id'), '');

		$criteria = AmortizationLib::getRegisterCriteria($amortizations);

		$this->assertEquals([21540000], array_keys($criteria['account']), 'et elles ne proposent aucun compte');

	}

}
?>
