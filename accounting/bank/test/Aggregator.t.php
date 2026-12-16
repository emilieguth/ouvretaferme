<?php
namespace bank;

/**
 * Le service bancaire vu de bank, sur une installation qui n'en déclare aucun : la copie publique du
 * logiciel. Les lectures rendent le vide, l'import lève, aucun compte ne peut être connecté, un accès
 * échu n'est pas signalé au menu, et les gestes sur une connexion n'ont pas d'adresse.
 *
 * L'absence de service se pose par réflexion sur le registre de AggregatorLib et de AggregatorUi : sur
 * ce poste, un package le remplit.
 *
 * Lancement : dev/test package=bank file=Aggregator
 */
class AggregatorTest extends \account\AccountingTest {

	public function setUp(): void {

		parent::setUp();

		new \ReflectionProperty(AggregatorLib::class, 'aggregator')->setValue(NULL, []);
		new \ReflectionProperty(AggregatorUi::class, 'aggregator')->setValue(NULL, []);

	}

	public function tearDown(): void {

		new \ReflectionProperty(AggregatorLib::class, 'aggregator')->setValue(NULL, NULL);
		new \ReflectionProperty(AggregatorUi::class, 'aggregator')->setValue(NULL, NULL);

		parent::tearDown();

	}

	private static function getOperations(): array {

		return array_fill_keys(AggregatorLib::OPERATIONS, fn() => NULL);

	}

	private function assertRefused(array $declarations, string $message): void {

		try {
			AggregatorLib::check($declarations);
			$this->assertTrue(FALSE, $message);
		} catch(\Exception) {
			$this->assertTrue(TRUE, $message);
		}

	}

	public function testCheck(): void {

		$this->assertEquals([], AggregatorLib::check([]), 'aucune déclaration, aucun service');
		$this->assertEquals(AggregatorLib::OPERATIONS, array_keys(AggregatorLib::check(['bank' => self::getOperations()])), 'une déclaration complète est rendue telle quelle');

		$this->assertRefused(['bank' => self::getOperations(), 'other' => self::getOperations()], 'deux services sont refusés');
		$this->assertRefused(['bank' => self::getOperations() + ['unknown' => fn() => NULL]], 'une opération inconnue est refusée');
		$this->assertRefused(['bank' => ['getAspspNames' => 'intval'] + self::getOperations()], 'une opération qui n\'est pas une closure est refusée');

		$operations = self::getOperations();
		unset($operations['importForAccount']);
		$this->assertRefused(['bank' => $operations], 'une opération manquante est refusée');

	}

	public function testWithoutAggregator(): void {

		$this->assertFalse(AggregatorLib::exists(), 'aucun service');
		$this->assertEquals([], AggregatorLib::getAspspNames('FR'), 'aucune banque reliée');
		$this->assertFalse(BankAccountLib::acceptConnection(), 'aucun compte ne peut être connecté');

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);
		\structure\FeatureLib::forget($eStructure);
		$eStructure->conf(\structure\Feature::class)['hasEnableBanking'] = TRUE;

		$eBankAccount = BankFixtureTest::createBankAccount();
		$eBankAccount['enableBankingAccountId'] = 'compte-'.uniqid();
		$eBankAccount['enableBankingAccessValidUntil'] = date('Y-m-d H:i:s', \Clock::shift('1 day ago'));
		// Le décor pose un accès échu, qu'aucun formulaire ne saisit : build() n'a rien à vérifier ici
		BankAccount::model()->update($eBankAccount, $eBankAccount->extracts(['enableBankingAccountId', 'enableBankingAccessValidUntil']));

		try {
			$this->assertFalse(BankAccountLib::hasEnableBankingAccessToRenew($eStructure), 'un accès échu n\'est pas signalé, faute de geste pour le renouveler');
		} finally {
			\structure\FeatureLib::forget($eStructure);
		}
		$this->assertEquals(NULL, AggregatorUi::url($this->eStructure, AggregatorUi::REFRESH), 'aucune adresse d\'actualisation');
		$this->assertEquals(NULL, AggregatorUi::url($this->eStructure, AggregatorUi::RECONNECT), 'aucune adresse de reconnexion');

		try {
			AggregatorLib::importForAccount($this->eStructure, new BankAccount(), automatic: TRUE);
			$this->assertTrue(FALSE, 'l\'import lève sans service');
		} catch(AggregatorMissingException $e) {
			$this->assertEquals(500, $e->getCode(), 'l\'import lève sans service, sous un code autre que 400');
		}

	}

}
?>
