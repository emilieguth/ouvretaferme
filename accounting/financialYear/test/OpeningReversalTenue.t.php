<?php
namespace financialYear;

/**
 * L'extourne à l'ouverture suit la tenue des comptes, pas le type de comptabilité.
 *
 * OpeningLib::open() conditionnait la contre-passation à `isCashAccounting() === FALSE` : un réel
 * simplifié tenu en trésorerie (comptabilité super-simplifiée de l'art. 74 du CGI) perdait ses
 * extournes, alors qu'il tient un bilan et peut porter un journal extournable comme un autre. La
 * seule tenue qui n'extourne rien est le livre des recettes, qui n'a pas de bilan et que open()
 * refuse en entrée. Mesuré en production le 16/09/2026 : la seule structure qui extourne est une
 * reprise FEC à l'engagement, aucune n'aurait perdu d'extourne, mais la requalification des 82
 * exercices étiquetés à l'engagement par erreur aurait fermé la porte aux suivantes.
 *
 * Décor posé à des années lointaines, comme CashReceiptsOrphanYear : la structure de référence
 * occupe les années courantes, et la transaction du harnais est annulée après chaque test. Chaque
 * tour de matrice avance de quatre ans pour ne pas recouper le précédent.
 *
 * Lancement : dev/test package=financialYear file=OpeningReversalTenue
 */
class OpeningReversalTenueTest extends \account\AccountingTest {

	const LEGAL_CATEGORY_GAEC = \structure\StructureSetting::CATEGORIE_GAEC;

	private \journal\JournalCode $eJournalCode;
	private \user\User $eUser;

	public function setUp(): void {

		parent::setUp();

		// createdBy vaut l'utilisateur connecté, que la ligne de commande n'a pas.
		$this->eUser = \user\User::model()
			->select(['id'])
			->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
			->get();

		\user\ConnectionLib::setOnline($this->eUser);

		$fw = new \FailWatch();

		$this->eJournalCode = new \journal\JournalCode();
		$this->eJournalCode->build(\journal\JournalCodeLib::getPropertiesCreate(), ['code' => 'EXT', 'name' => 'Extourne', 'isReversable' => TRUE]);

		$fw->validate();

		\journal\JournalCodeLib::create($this->eJournalCode);

	}

	/**
	 * Deux exercices consécutifs de la tenue et du type demandés, le premier portant une charge
	 * constatée d'avance au journal extournable. Au livre des recettes, build() impose le micro-BA
	 * et la trésorerie ; ailleurs le réel simplifié garde le type posté.
	 */
	private function stage(int $year, string $accountingMode, string $accountingType): array {

		$taxSystem = match($accountingMode) {
			FinancialYear::ACCOUNTING => FinancialYear::BA_REEL_SIMPLIFIE,
			FinancialYear::CASH_RECEIPTS => FinancialYear::MICRO_BA,
		};

		$cFinancialYear = new \Collection();

		foreach([$year, $year + 1] as $y) {

			$cFinancialYear[$y] = FinancialYearLib::initializeFirst($this->eStructure, [
				'startDate' => $y.'-01-01',
				'endDate' => $y.'-12-31',
				'taxSystem' => $taxSystem,
				'accountingMode' => $accountingMode,
				'accountingType' => $accountingType,
				'plan' => FinancialYear::AGRICULTURAL,
				'legalCategory' => self::LEGAL_CATEGORY_GAEC,
			], origin: 'onboarding');

		}

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach([['486', '48600000', \journal\Operation::DEBIT], ['616', '61600000', \journal\Operation::CREDIT]] as [$accountNumber, $accountLabel, $type]) {

			$eOperation = new \journal\Operation([
				'financialYear' => $cFinancialYear[$year],
				'journalCode' => $this->eJournalCode,
				'accountNumber' => $accountNumber,
				'accountLabel' => $accountLabel,
				'date' => $year.'-12-31',
				'description' => 'Charge constatée d\'avance',
				'document' => 'CCA-'.$year,
				'documentDate' => $year.'-12-31',
				'amount' => 743.00,
				'type' => $type,
				'number' => 4242,
				'validatedAt' => ($year + 1).'-01-24 10:00:00',
				'hash' => $hash,
				'createdBy' => $this->eUser,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

		return [$cFinancialYear[$year], $cFinancialYear[$year + 1]];

	}

	/** Les lignes extournées de l'exercice ouvert : le journal EXT n'y écrit rien, l'extourne va aux OD de bilan. */
	private function getReversed(FinancialYear $eFinancialYear): \Collection {

		return \journal\Operation::model()
			->select(['accountLabel', 'type', 'amount'])
			->whereFinancialYear($eFinancialYear)
			->where('description LIKE "%Charge constatée d\'avance%"')
			->sort(['accountLabel' => SORT_ASC])
			->getCollection();

	}

	/**
	 * La matrice des tenues, les deux types de comptabilité pour la tenue complète : l'extourne
	 * s'écrit dès que l'exercice tient un bilan, le livre des recettes est refusé avant tout.
	 */
	public function testReversalFollowsAccountingMode(): void {

		$year = 1930;

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$year) {

			$accountingTypes = match($accountingMode) {
				FinancialYear::ACCOUNTING => [FinancialYear::CASH, FinancialYear::ACCRUAL],
				FinancialYear::CASH_RECEIPTS => [FinancialYear::CASH],
			};

			foreach($accountingTypes as $accountingType) {

				$label = $accountingMode.' / '.$accountingType.', hasVat '.(int)$hasVat;

				[$eFinancialYearPrevious, $eFinancialYear] = $this->stage($year, $accountingMode, $accountingType);

				$this->assertEquals($accountingType, $eFinancialYear['accountingType'], $label.' : le décor porte bien le type demandé');

				if($accountingMode === FinancialYear::CASH_RECEIPTS) {

					$refused = FALSE;

					try {
						OpeningLib::open($eFinancialYearPrevious, $eFinancialYear, [(string)$this->eJournalCode['id']]);
					} catch(\NotExpectedAction) {
						$refused = TRUE;
					}

					$this->assertTrue($refused, $label.' : le livre des recettes n\'ouvre pas, donc n\'extourne pas');

				} else {

					OpeningLib::open($eFinancialYearPrevious, $eFinancialYear, [(string)$this->eJournalCode['id']]);

					$cOperationReversed = $this->getReversed($eFinancialYear);

					$this->assertEquals(2, $cOperationReversed->count(), $label.' : les deux lignes sont contre-passées dans l\'exercice ouvert');

					$byAccount = [];
					foreach($cOperationReversed as $eOperation) {
						$byAccount[$eOperation['accountLabel']] = $eOperation['type'];
					}

					$this->assertEquals(\journal\Operation::CREDIT, $byAccount['48600000'] ?? NULL, $label.' : la CCA débitée à la clôture est créditée à l\'ouverture');
					$this->assertEquals(\journal\Operation::DEBIT, $byAccount['61600000'] ?? NULL, $label.' : la charge créditée à la clôture est débitée à l\'ouverture');

					$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYear), $label.' : l\'exercice ouvert reste équilibré');

				}

				// Chaque tour repart d'un terrain vierge : la transaction du harnais ne s'annule
				// qu'entre tests, pas entre tours.
				\journal\Operation::model()->whereFinancialYear('IN', [$eFinancialYearPrevious, $eFinancialYear])->delete();
				FinancialYear::model()->whereId('IN', [$eFinancialYearPrevious, $eFinancialYear])->delete();
				FinancialYearLib::deleteCache($this->eStructure);

				$year += 4;

			}

		});

		$this->assertEquals(1930 + 6 * 4, $year, '2 tenues × 2 assujettissements, la tenue complète dans les deux types : 6 tours');

	}

	/** Un journal non sélectionné à l'ouverture n'est pas extourné, quel que soit le type. */
	public function testUnselectedJournalIsNotReversed(): void {

		[$eFinancialYearPrevious, $eFinancialYear] = $this->stage(1990, FinancialYear::ACCOUNTING, FinancialYear::CASH);

		OpeningLib::open($eFinancialYearPrevious, $eFinancialYear, []);

		$this->assertEquals(0, $this->getReversed($eFinancialYear)->count(), 'aucun journal coché, aucune extourne');

	}

}
?>
