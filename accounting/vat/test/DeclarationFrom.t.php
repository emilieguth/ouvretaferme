<?php
namespace vat;

/**
 * Les déclarations de TVA qu'un changement daté de l'onglet TVA touche (`StructureLib::getVatDeclarationsFrom()`,
 * qui les lit par `DeclarationLib::getFrom()`) : celles dont la période finit à partir de la date d'effet.
 *
 * Quand la structure devient non redevable, une déclaration dont la période commence à partir de cette date ne peut
 * plus générer ses écritures (`doCreateOperations`, accounting/vat/page/declaration.p.php) : `blocked` la marque tant
 * qu'elle n'est pas passée en comptabilité. Au livre des recettes, aucune déclaration ne se comptabilise
 * (`Declaration::acceptAccount()`), et rien n'est donc perdu : les quatre régimes sont parcourus pour le vérifier.
 *
 * Les exercices et les déclarations sont posés en 2033, que la structure de référence n'occupe pas.
 *
 * Lancement : dev/test package=vat file=DeclarationFrom
 */
class DeclarationFromTest extends \account\AccountingTest {

	private \user\User $eUser;

	public function init(): void {

		parent::init();

		$this->eStructure = \structure\Structure::model()->select(\structure\Structure::getSelection())->whereId(static::STRUCTURE)->get();

		\structure\Structure::setConnected(\structure\StructureLib::getById($this->eStructure['id']));

	}

	public function testTheDeclarationsEndingFromTheDateAreReturned(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->decor($accountingMode);

			$cDeclaration = \structure\StructureLib::getVatDeclarationsFrom($this->eStructure, '2033-02-01', FALSE);

			$this->assertEquals(['2033-01-01', '2033-04-01', '2033-07-01', '2033-10-01'], $cDeclaration->getColumn('from'), $label.' : le premier trimestre finit après le 01/02, il est touché ; les trimestres sont rendus dans l\'ordre');

			$blocked = $cDeclaration->makeArray(fn(Declaration $eDeclaration) => $eDeclaration['blocked']);

			$this->assertEquals(match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => [FALSE, FALSE, TRUE, TRUE],
				\financialYear\FinancialYear::CASH_RECEIPTS => [FALSE, FALSE, FALSE, FALSE],
			}, $blocked, $label.' : le premier trimestre commence avant la date, le deuxième est déjà passé en comptabilité, les deux derniers ne le sont pas');

		});

	}

	public function testOnlyANonRedevableChangeBlocks(): void {

		$this->decor(\financialYear\FinancialYear::ACCOUNTING);

		foreach([
			'redevable' => TRUE,
			'exigibilité' => NULL,
		] as $label => $hasVat) {

			$cDeclaration = \structure\StructureLib::getVatDeclarationsFrom($this->eStructure, '2033-02-01', $hasVat);

			$this->assertEquals(4, $cDeclaration->count(), $label.' : les déclarations touchées sont rendues');
			$this->assertEquals([], array_filter($cDeclaration->makeArray(fn(Declaration $eDeclaration) => $eDeclaration['blocked'])), $label.' : aucune ne perd ses écritures');

		}

	}

	/** La pesée du changement pose une seule alerte sur les déclarations qu'il touche, et aucune ligne sans déclaration. */
	public function testTheWeighAlertsOnTheDeclarations(): void {

		$this->decor(\financialYear\FinancialYear::ACCOUNTING);

		$consequences = DeclarationUi::getWeighConsequences(\structure\StructureLib::getVatDeclarationsFrom($this->eStructure, '2033-02-01', FALSE));

		$this->assertEquals(1, count($consequences), 'une seule ligne, en alerte');
		$this->assertTrue($consequences[0]['alert'], 'la ligne est une alerte');

		$this->assertEquals([], DeclarationUi::getWeighConsequences(new \Collection()), 'aucune déclaration, aucune ligne');

	}

	private function decor(string $accountingMode): void {

		// Écriture de masse hors Lib, sur l'année que le régime précédent a posée : le rollback de la méthode rend les
		// tables intactes.
		Declaration::model()
			->whereFrom('LIKE', '2033-%')
			->delete();

		\financialYear\FinancialYear::model()
			->whereStartDate('2033-01-01')
			->delete();

		$eFinancialYear = new \financialYear\FinancialYear([
			'startDate' => '2033-01-01',
			'endDate' => '2033-12-31',
			'status' => \financialYear\FinancialYear::OPEN,
			'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
			'plan' => \financialYear\FinancialYear::AGRICULTURAL,
			'accountingMode' => $accountingMode,
			'accountingType' => \financialYear\FinancialYear::CASH,
			'vatSystem' => \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE,
			'vatFrequency' => \financialYear\FinancialYear::QUARTERLY,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
		]);

		// Hors build() et hors Lib : le cas veut un exercice à la tenue qu'il parcourt, sans ce que
		// `FinancialYearLib::create()` y ajoute (fonctionnalité de la structure, plan comptable), qu'il ne lit pas.
		\financialYear\FinancialYear::model()->insert($eFinancialYear);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->insertDeclaration($eFinancialYear, '2032-10-01', '2032-12-31', NULL);
		$this->insertDeclaration($eFinancialYear, '2033-01-01', '2033-03-31', NULL);
		$this->insertDeclaration($eFinancialYear, '2033-04-01', '2033-06-30', '2033-07-20 10:00:00');
		$this->insertDeclaration($eFinancialYear, '2033-07-01', '2033-09-30', NULL);
		$this->insertDeclaration($eFinancialYear, '2033-10-01', '2033-12-31', NULL);

	}

	private function insertDeclaration(\financialYear\FinancialYear $eFinancialYear, string $from, string $to, ?string $accountedAt): void {

		Declaration::model()
			->whereFrom($from)
			->delete();

		$eDeclaration = new Declaration([
			'financialYear' => $eFinancialYear,
			'from' => $from,
			'to' => $to,
			'limit' => $to,
			'cerfa' => Declaration::CA3,
			'cerfaYear' => (int)mb_substr($from, 0, 4),
			'data' => [],
			'status' => ($accountedAt === NULL) ? Declaration::DECLARED : Declaration::ACCOUNTED,
			'accountedAt' => $accountedAt,
			'createdBy' => $this->user(),
			'updatedBy' => $this->user(),
		]);

		// Hors build() : `DeclarationLib::saveCerfa()` tire le formulaire de l'exercice et enregistre un brouillon, quand
		// le cas fixe la période et l'état de comptabilisation. La transaction de la méthode l'emporte.
		Declaration::model()->insert($eDeclaration);

	}

	/**
	 * Un administrateur de la structure de référence : les déclarations exigent un auteur.
	 */
	private function user(): \user\User {

		if(isset($this->eUser) === FALSE) {

			$this->eUser = \structure\Member::model()
				->select(['user'])
				->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
				->where('m1.structure', $this->eStructure['id'])
				->where('m1.status', \structure\Member::IN)
				->sort(['m1.id' => SORT_ASC])
				->get()['user'];

		}

		return $this->eUser;

	}

}
?>
