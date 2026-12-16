<?php
namespace bank;

/**
 * La connexion bancaire à renouveler : la fenêtre dans laquelle le cron du matin l'annonce, et la
 * relecture au traitement, qui se tait dès que la connexion n'est plus à renouveler.
 *
 * Posé sur le décor bancaire et non lu dans la base de développement : l'import de la production
 * efface `enableBankingAccountId` de tous les comptes, il n'y reste donc aucune connexion à relire.
 * Le compte du décor reçoit une connexion à la main, dans la transaction d'`AccountingTest`, qui
 * emporte aussi la tâche mise en file.
 *
 * Lancement : dev/test package=bank file=NotificationAccessExpired
 */
class NotificationAccessExpiredTest extends BankFixtureTest {

	const NOW = 1790000000;

	private \Closure $enabledInitial;

	public function setUp(): void {

		parent::setUp();

		$this->enabledInitial = \notification\NotificationSetting::$enabled;

		\notification\NotificationSetting::$enabled = fn(\structure\Structure $eStructure): bool => TRUE;

	}

	public function tearDown(): void {

		\notification\NotificationSetting::$enabled = $this->enabledInitial;

		parent::tearDown();

	}

	/**
	 * L'échéance elle-même est dans la fenêtre, le septième jour révolu n'y est plus, et un compte
	 * encore valable n'y entre pas.
	 */
	public function testTheWindowFollowsTheValidity(): void {

		$days = NotificationLib::ACCESS_EXPIRED_DAYS;

		$cases = [
			[self::NOW, TRUE, 'l\'accès échu à l\'instant'],
			[self::NOW - 1, TRUE, 'l\'accès échu depuis une seconde'],
			[self::NOW - $days * 86400 + 1, TRUE, 'l\'accès échu depuis presque '.$days.' jours'],
			[self::NOW - $days * 86400, FALSE, 'l\'accès échu depuis '.$days.' jours révolus'],
			[self::NOW + 1, FALSE, 'l\'accès encore valable une seconde'],
		];

		foreach($cases as [$validUntil, $expected, $label]) {

			$eBankAccount = new BankAccount(['enableBankingAccessValidUntil' => date('Y-m-d H:i:s', $validUntil)]);

			$this->assertEquals($expected, NotificationLib::isAccessJustExpired($eBankAccount, self::NOW), $label);

		}

		$this->assertFalse(NotificationLib::isAccessJustExpired(new BankAccount(['enableBankingAccessValidUntil' => NULL]), self::NOW), 'un compte sans échéance n\'a rien qui ait expiré');

	}

	/**
	 * Le compte échu s'annonce avec sa banque et son nom, puis se tait s'il a été reconnecté ou
	 * déconnecté avant le traitement.
	 */
	public function testDescribe(): void {

		$eBankAccount = $this->connect(date('Y-m-d H:i:s', strtotime('- 2 days')));

		$eNotification = NotificationLib::describe(NotificationLib::ACCESS_EXPIRED, $this->eStructure, $eBankAccount['id']);

		$this->assertTrue($eNotification->notEmpty(), 'un compte connecté dont l\'accès est échu s\'annonce');

		if($eNotification->notEmpty()) {
			$this->assertEquals(['bank' => 'zzTest banque', 'account' => $eBankAccount['description']], $eNotification['content']);
		}

		$this->connect(date('Y-m-d H:i:s', strtotime('+ 180 days')), $eBankAccount);

		$this->assertTrue(NotificationLib::describe(NotificationLib::ACCESS_EXPIRED, $this->eStructure, $eBankAccount['id'])->empty(), 'un compte reconnecté avant le traitement ne s\'annonce pas');

		$this->connect(date('Y-m-d H:i:s', strtotime('- 2 days')), $eBankAccount);

		BankAccountLib::revokeEnableBanking($eBankAccount);

		$this->assertTrue(NotificationLib::describe(NotificationLib::ACCESS_EXPIRED, $this->eStructure, $eBankAccount['id'])->empty(), 'un compte déconnecté ne s\'annonce pas');

		$this->assertTrue(NotificationLib::describe(NotificationLib::ACCESS_EXPIRED, $this->eStructure, 999999999)->empty(), 'un compte absent de la base ne s\'annonce pas');

	}

	public function testEmit(): void {

		$eBankAccount = $this->connect(date('Y-m-d H:i:s', strtotime('- 2 days')));

		NotificationLib::accessExpired($this->eStructure, $eBankAccount);

		$count = \queue\Task::model()
			->whereReference($this->eStructure['id'])
			->whereAction(\notification\NotificationLib::getAction(NotificationLib::ACCESS_EXPIRED))
			->whereElement($eBankAccount['id'])
			->count();

		$this->assertEquals(1, $count, 'le compte échu est mis en file sous sa structure');

	}

	/**
	 * Une connexion posée par le modèle : aucun geste du produit ne l'écrit sans passer par la banque
	 * (`EnableBankingConnectionLib::saveAccountConnection()`).
	 */
	private function connect(string $validUntil, BankAccount $eBankAccount = new BankAccount()): BankAccount {

		if($eBankAccount->empty()) {
			$eBankAccount = self::createBankAccount();
		}

		$eBankAccount['enableBankingAccountId'] = 'zzTest-'.uniqid();
		$eBankAccount['aspspName'] = 'zzTest banque';
		$eBankAccount['enableBankingAccessValidUntil'] = $validUntil;

		BankAccount::model()
			->select(['enableBankingAccountId', 'aspspName', 'enableBankingAccessValidUntil'])
			->update($eBankAccount);

		return $eBankAccount;

	}

}
?>
