<?php
namespace proof;

/**
 * La forme juridique de l'exercice où la dépense s'écrit décide des comptes qu'on propose à une dépense payée de sa
 * poche, et du 646 d'un appel de cotisations :
 * - les sociétés sont celles de la liste des formes juridiques (`\cash\CashSetting::SOCIETY_LEGAL_CATEGORIES`), la
 *   société créée de fait (2200) et la société en participation (2300) comprises (Code civil, art. 1871 et 1873) : le
 *   compte courant d'un associé, sans le 108 (PCG, art. 1214-45) ;
 * - l'entreprise individuelle reçoit le 108 (PCG, art. 1211-10), et une autre forme (9999) les deux au choix ;
 * - le 646 des cotisations de l'exploitant se propose selon la forme de l'exercice où la charge s'écrit, et selon la
 *   forme de la structure seulement sans exercice.
 *
 * La structure porte aujourd'hui une forme contraire à celle de l'exercice, que la décision ne doit pas lire. Chaque cas
 * parcourt les quatre régimes, la comptabilité complète à l'engagement comme en trésorerie.
 *
 * Lancement : dev/test package=proof file=SocietyLegalCategory
 */
class SocietyLegalCategoryTest extends ProofFixtureTest {

	public function setUp(): void {

		parent::setUp();

		$this->connectAuthor();

	}

	/** « Hors des charges », « Payé par » d'un justificatif et du panneau de lot, pour chaque forme de la liste. */
	public function testKindOfEachLegalCategory(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$categories = [
			\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL => WithoutProofLib::INDIVIDUAL,
			\structure\StructureSetting::CATEGORIE_JURIDIQUE_AUTRE => WithoutProofLib::UNKNOWN,
		];

		foreach(\cash\CashSetting::SOCIETY_LEGAL_CATEGORIES as $category) {
			$categories[$category] = WithoutProofLib::COMPANY;
		}

		$this->assertEquals(WithoutProofLib::COMPANY, $categories[2200], 'la société créée de fait est une société');
		$this->assertEquals(WithoutProofLib::COMPANY, $categories[\structure\StructureSetting::CATEGORIE_JURIDIQUE_SOCIETE_EN_PARTICIPATION], 'la société en participation est une société');
		$this->assertEquals(WithoutProofLib::UNKNOWN, WithoutProofLib::getKind(new \structure\Structure(['legalCategory' => NULL])), 'une forme non renseignée');

		$owner = (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS;

		$this->eachForm(array_keys($categories), function(string $label, int $category) use($categories, $owner) {

			$kind = $categories[$category];
			$eFinancialYear = $this->getFinancialYearFresh();

			$this->assertEquals($kind, WithoutProofLib::getKind($eFinancialYear), $label.' : la forme de l\'exercice');

			$withoutProof = WithoutProofLib::prepare(\structure\Structure::getConnected(), $eFinancialYear, 10.0);

			$this->assertEquals($kind, $withoutProof['kind'], $label.' : hors des charges');
			$this->assertEquals($kind !== WithoutProofLib::COMPANY, $withoutProof['cAccount']->offsetExists($owner), $label.' : le 108 hors des charges, sauf pour une société');

			$eStructure = clone \structure\Structure::getConnected();
			$eStructure['eFinancialYear'] = $eFinancialYear;

			$payers = WritingBatchLib::getPayers($eStructure);

			$this->assertEquals($kind !== WithoutProofLib::INDIVIDUAL, $payers['withAssociate'], $label.' : « Un associé » au panneau de lot, sauf pour une entreprise individuelle');
			$this->assertEquals($kind !== WithoutProofLib::COMPANY, $payers['cAccountPayer']->offsetExists($owner), $label.' : le 108 au panneau de lot, sauf pour une société');

			$eProof = WritingLib::getProof($this->createReadProof()['id']);
			$proofWriting = WritingLib::prepareJournal($eProof, WritingLib::getFinancialYearForJournal($eProof, $eFinancialYear));

			$this->assertEquals($kind, $proofWriting['kind'], $label.' : « Payé par » d\'un justificatif');
			$this->assertEquals($kind !== WithoutProofLib::INDIVIDUAL, $proofWriting['withAssociate'], $label.' : « Un associé » proposé, sauf pour une entreprise individuelle');

		});

	}

	/**
	 * Le 646 se propose à un appel de cotisations dans un exercice tenu en entreprise individuelle, même sous une
	 * structure devenue société, et ne se propose pas dans un exercice en société, même sous une structure devenue
	 * entreprise individuelle. Sans exercice, la forme de la structure décide.
	 */
	public function testSocialContributionFollowsTheFinancialYear(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$social = \account\AccountLabelLib::pad(\account\AccountSetting::PERSONAL_SOCIAL_CHARGE_CLASS);

		$this->eachForm([
			\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
			\structure\StructureSetting::CATEGORIE_JURIDIQUE_SARL,
			2200,
			\structure\StructureSetting::CATEGORIE_JURIDIQUE_AUTRE,
		], function(string $label, int $category) use($social) {

			$isIndividual = ($category === \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

			$eProof = new Proof([
				'nature' => Proof::SOCIAL_CONTRIBUTION,
				'associate' => new \thirdParty\ThirdParty(),
				'thirdParty' => new \thirdParty\ThirdParty(),
			]);

			$this->assertEquals($isIndividual ? $social : NULL, WritingLib::getAccountLabel($eProof, WritingLib::FULL, $this->getFinancialYearFresh()), $label.' : le 646 selon la forme de l\'exercice');

			// Sans exercice, la forme de la structure, contraire à celle de l'exercice
			$this->assertEquals($isIndividual ? NULL : $social, WritingLib::getAccountLabel($eProof, WritingLib::FULL, new \financialYear\FinancialYear()), $label.' : sans exercice, la forme de la structure');

		});

	}

	/**
	 * Chaque régime, puis chaque forme : celle de l'exercice s'écrit en base, dans la transaction, et la structure
	 * connectée en porte une contraire, l'entreprise individuelle pour une autre forme et la SARL pour l'entreprise
	 * individuelle, sur une copie que le `finally` rend.
	 */
	private function eachForm(array $categories, \Closure $scenario): void {

		$eStructureConnected = \structure\Structure::getConnected();
		$hasVatBefore = $eStructureConnected->conf()['hasVat'];

		try {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eStructureConnected, $categories, $scenario) {

				// La comptabilité complète se tient à l'engagement ou en trésorerie, le livre des recettes en trésorerie seulement
				$accountingTypes = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS)
					? [\financialYear\FinancialYear::CASH]
					: [\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH];

				foreach($accountingTypes as $accountingType) {

					\structure\Structure::setConnected($eStructureConnected);

					$this->setRegime($accountingMode, $accountingType);
					$this->setHasVat($hasVat);

					foreach($categories as $category) {

						\financialYear\FinancialYear::model()->update($this->getFinancialYear(), ['legalCategory' => $category]);
						\financialYear\FinancialYearLib::deleteCache($this->eStructure);

						$eStructureToday = clone $eStructureConnected;
						$eStructureToday['legalCategory'] = ($category === \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL)
							? \structure\StructureSetting::CATEGORIE_JURIDIQUE_SARL
							: \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;

						\structure\Structure::setConnected($eStructureToday);

						$scenario($accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA').', exercice en '.$category.', structure en '.$eStructureToday['legalCategory'], $category);

					}

				}

			});

		} finally {
			\structure\Structure::setConnected($eStructureConnected);
			$this->setHasVat($hasVatBefore);
		}

	}

	/** L'exercice du décor relu en base : celui de `getFinancialYear()` garde la forme et le régime d'avant. */
	private function getFinancialYearFresh(): \financialYear\FinancialYear {
		return \financialYear\FinancialYearLib::getById($this->getFinancialYear()['id']);
	}

	private function setRegime(string $accountingMode, string $accountingType): void {

		\financialYear\FinancialYear::model()->update($this->getFinancialYear(), [
			'accountingMode' => $accountingMode,
			'accountingType' => $accountingType,
		]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	/** Un ticket de 144,66 € TTC à 20 % tel que la lecture le laisse, comme dans `WritingJournal`. */
	private function createReadProof(): Proof {

		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['date'] = $this->getFinancialYear()['startDate'];
		$eProof['amount'] = 144.66;
		$eProof['vatByRate'] = [['rate' => 20, 'base' => 120.55, 'amount' => 24.11]];
		$eProof['currency'] = 'EUR';

		ProofLib::update($eProof, ['reading', 'date', 'amount', 'vatByRate', 'currency']);

		return $eProof;

	}

}
?>
