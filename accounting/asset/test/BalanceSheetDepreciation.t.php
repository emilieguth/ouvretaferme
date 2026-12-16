<?php
namespace asset;

/**
 * Une dépréciation d'immobilisation (compte 29x) vient en déduction de l'actif, jamais au brut.
 *
 * Le bilan présente l'actif en trois colonnes : brut, amortissements et dépréciations, net. Le brut
 * se lit sur les comptes 2xx et le déductible sur les 28x. Les 29x, eux, n'étaient nulle part :
 * exclus d'aucune requête, ils tombaient dans le brut, où leur solde créditeur créait une ligne de
 * classe « 291 » au montant négatif au lieu de minorer la valeur nette du bien déprécié.
 *
 * Le défaut est dormant tant que la dépréciation n'est pas en service — aucune écriture 29x sur les
 * 412 bases de la copie de production — mais il se réveillerait au premier usage, et le chantier
 * dépréciation est justement le prochain.
 *
 * Lancement : dev/test package=asset file=BalanceSheetDepreciation
 */
class BalanceSheetDepreciationTest extends \account\AccountingTest {

	private const AMOUNT = 500.0;

	private function eFinancialYear(): \financialYear\FinancialYear {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ouvert courant sur la structure de référence #'.static::STRUCTURE);
		}

		return $eFinancialYear;

	}

	/** Le bilan indexé par classe à trois chiffres, tel que le lit BalanceSheetLib. */
	private function balanceSheet(\financialYear\FinancialYear $eFinancialYear): array {

		$data = [];

		foreach(AssetLib::getDataForBalanceSheet($eFinancialYear, new \financialYear\FinancialYear(), isOpening: FALSE) as $line) {
			$data[$line['class']] = $line;
		}

		return $data;

	}

	/**
	 * Une classe d'immobilisation réellement présente au bilan, pour y accrocher la dépréciation :
	 * une classe absente serait ignorée par la boucle des 28x et le test ne prouverait rien.
	 */
	private function assetClassOnBalanceSheet(array $balanceSheet): ?string {

		foreach($balanceSheet as $class => $line) {
			if($line['currentBrut'] > self::AMOUNT) {
				return $class;
			}
		}

		return NULL;

	}

	/**
	 * Pose une valeur brute d'immobilisation sur l'exercice, quand le bilan n'en porte aucune.
	 *
	 * Le compte se prend dans le plan de la structure plutôt qu'écrit en dur : le test doit accrocher
	 * sa dépréciation à un compte qui existe vraiment, sinon la dérivation vers le 29x ne trouve rien.
	 */
	private function createGrossValue(\financialYear\FinancialYear $eFinancialYear): string {

		$eAccount = \account\Account::model()
			->select(['id', 'class', 'journalCode'])
			->where('class LIKE "21%"')
			->sort(['class' => SORT_ASC])
			->get();

		if($eAccount->empty()) {
			throw new \Exception('Aucun compte d\'immobilisation corporelle dans le plan de la structure de référence #'.static::STRUCTURE);
		}

		\journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => $eAccount['journalCode']['id'] ?? \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => $eAccount['class'],
			'accountLabel' => str_pad($eAccount['class'], 8, '0'),
			'date' => $eFinancialYear['startDate'],
			'paymentDate' => NULL,
			'description' => 'Test valeur brute',
			'document' => 'Test valeur brute',
			'amount' => self::AMOUNT * 10,
			'type' => \journal\Operation::DEBIT,
			'vatRate' => 0,
		]);

		return mb_substr(str_pad($eAccount['class'], 8, '0'), 0, 3);

	}

	public function testDepreciationLowersNetValueInsteadOfGross(): void {

		$eFinancialYear = $this->eFinancialYear();

		// La classe se prend dans le bilan quand il en porte une, et se pose sinon. Le test tenait
		// jusqu'ici à ce que l'exercice ouvert de la structure de référence porte déjà un brut
		// suffisant : une seule écriture de 512 € y suffisait, et une cession d'essai de 750 € l'a fait
		// basculer en négatif. Il levait alors une exception, qui interrompait la suite entière et
		// emportait 201 assertions derrière un « 0 failed » rassurant.
		$assetClass = $this->assetClassOnBalanceSheet($this->balanceSheet($eFinancialYear));

		if($assetClass === NULL) {
			$assetClass = $this->createGrossValue($eFinancialYear);
		}

		$before = $this->balanceSheet($eFinancialYear);

		// Le compte de dépréciation de cette classe : 215 → 2915, comme 215 → 2815 pour l'amortissement.
		$depreciationClass = mb_substr($assetClass, 0, 1).'9'.mb_substr($assetClass, 1);

		$eOperationTemplate = \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereFinancialYear($eFinancialYear)
			->sort(['id' => SORT_DESC])
			->get();

		\journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => $eOperationTemplate['journalCode']['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => \account\AccountSetting::ASSET_DEPRECIATION_CLASS,
			'accountLabel' => str_pad($depreciationClass, 8, '0'),
			'date' => $eFinancialYear['startDate'],
			'paymentDate' => NULL,
			'description' => 'Test dépréciation',
			'document' => 'Test dépréciation',
			'amount' => self::AMOUNT,
			'type' => \journal\Operation::CREDIT,
			'vatRate' => 0,
		]);

		$after = $this->balanceSheet($eFinancialYear);

		// Aucune ligne parasite : une dépréciation n'est pas une immobilisation.
		$this->assertTrue(
			array_key_exists(mb_substr($depreciationClass, 0, 3), $after) === FALSE,
			'la dépréciation ne crée pas sa propre ligne d\'actif'
		);

		$this->assertEquals($before[$assetClass]['currentBrut'], $after[$assetClass]['currentBrut'], 'le brut est inchangé');

		$this->assertEquals(
			round($before[$assetClass]['currentDepreciation'] + self::AMOUNT, 2),
			round($after[$assetClass]['currentDepreciation'], 2),
			'la dépréciation s\'ajoute au déductible'
		);

		$this->assertEquals(
			round($before[$assetClass]['currentNet'] - self::AMOUNT, 2),
			round($after[$assetClass]['currentNet'], 2),
			'et la valeur nette baisse d\'autant'
		);

	}

	/**
	 * Le pendant du précédent, côté équilibre. getUnbookedAmortization() mesure l'écart entre ce que
	 * le bilan applique sur l'actif et ce que le journal a réellement écrituré, pour réinjecter la
	 * différence en charge simulée sur un exercice ouvert. Une dépréciation écriturée figure des deux
	 * côtés : elle ne doit donc rien changer à cet écart. L'oublier au journal la ferait passer pour
	 * une charge à simuler, en plus de la charge déjà comptabilisée avec elle.
	 */
	public function testBookedDepreciationDoesNotWidenTheUnbookedGap(): void {

		$eFinancialYear = $this->eFinancialYear();

		$assetClass = $this->assetClassOnBalanceSheet($this->balanceSheet($eFinancialYear));

		if($assetClass === NULL) {
			$assetClass = $this->createGrossValue($eFinancialYear);
		}

		$before = AssetLib::getUnbookedAmortization($eFinancialYear);

		$depreciationClass = mb_substr($assetClass, 0, 1).'9'.mb_substr($assetClass, 1);

		$eOperationTemplate = \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereFinancialYear($eFinancialYear)
			->sort(['id' => SORT_DESC])
			->get();

		\journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => $eOperationTemplate['journalCode']['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => \account\AccountSetting::ASSET_DEPRECIATION_CLASS,
			'accountLabel' => str_pad($depreciationClass, 8, '0'),
			'date' => $eFinancialYear['startDate'],
			'paymentDate' => NULL,
			'description' => 'Test dépréciation',
			'document' => 'Test dépréciation',
			'amount' => self::AMOUNT,
			'type' => \journal\Operation::CREDIT,
			'vatRate' => 0,
		]);

		$this->assertEquals($before, AssetLib::getUnbookedAmortization($eFinancialYear), 'l\'écart à simuler est inchangé');

	}

}
?>
