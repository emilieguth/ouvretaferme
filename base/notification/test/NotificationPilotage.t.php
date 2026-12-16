<?php
namespace notification;

/**
 * Ce qu'une structure reçoit et voit sans l'offre Pilotage (décidé le 2026-11-17, pistes C, O1 et R1 du chantier
 * parcours-payant) : la porte et l'exemption de trois sortes de groupes, l'offre à proposer, les réglages réduits aux
 * types ouverts, la cloche bornée comme la liste, et une ligne écrite hors de l'offre qui reste masquée puis revient.
 *
 * La porte se ferme par `NotificationSetting::$pilotage`, que le décor ouvre pour tout le fichier : chaque cas qui parle
 * du côté fermé la referme, et la rouvre pour éprouver l'autre sens.
 *
 * Lancement : dev/test package=notification file=NotificationPilotage
 */
class NotificationPilotageTest extends NotificationFixtureTest {

	public function testGate(): void {

		$this->close();

		foreach([\structure\Structure::EDUCATION, \structure\Structure::NETWORK, \structure\Structure::ACCOUNTING] as $communityType) {
			$this->assertTrue(NotificationSetting::isPilotageOpen(self::getStructure(\structure\Structure::COMMUNITY, $communityType)), 'un groupe '.$communityType.' reçoit tout sans l\'offre');
			$this->assertTrue(NotificationSetting::isPilotageExempt(self::getStructure(\structure\Structure::COMMUNITY, $communityType)), 'et le cachet de l\'offre se tait pour lui');
		}

		$this->assertFalse(NotificationSetting::isPilotageExempt(self::getStructure(\structure\Structure::AMAP)), 'le cachet reste pour une AMAP');

		$this->assertFalse(NotificationSetting::isPilotageOpen(self::getStructure(\structure\Structure::AMAP)), 'une AMAP suit l\'offre');
		$this->assertFalse(NotificationSetting::isPilotageOpen(self::getStructure(\structure\Structure::PRODUCER)), 'une ferme suit l\'offre');

		$this->open();

		$this->assertTrue(NotificationSetting::isPilotageOpen(self::getStructure(\structure\Structure::PRODUCER)), 'avec l\'offre, la ferme reçoit tout');

	}

	public function testLockOffer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->assertEquals([], NotificationLib::getLockOffer($this->eStructure), 'avec l\'offre, aucun écran fermé');

		$this->close();

		$featureOffer = NotificationLib::getLockOffer($this->eStructure);

		if(\structure\StructureSetting::hasSubscriptionPackage()) {
			$this->assertDiffer([], $featureOffer, 'sans l\'offre, l\'écran fermé propose une offre');
		} else {
			$this->assertEquals([], $featureOffer, 'sans le package des abonnements, rien ne se ferme');
		}

	}

	public function testSettings(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eMember = $this->getMemberOf($this->eUserAdmin, $this->eStructure);

		$this->assertTrue(array_key_exists(\shop\NotificationLib::SALE, NotificationLib::getSettings($this->eStructure, $eMember)), 'avec l\'offre, la commande se règle');

		$this->close();

		$settings = NotificationLib::getSettings($this->eStructure, $eMember);

		$this->assertFalse(array_key_exists(\shop\NotificationLib::SALE, $settings), 'sans l\'offre, la commande ne se règle plus');
		$this->assertEquals([], array_filter(array_keys($settings), fn(string $type) => NotificationLib::getType($type)['pilotage']), 'sans l\'offre, seuls les types ouverts se règlent');
		$this->assertFalse(NotificationLib::isSettable($this->eStructure, $eMember, \shop\NotificationLib::SALE, NotificationSetting::OFF), 'un POST sur un type de l\'offre est refusé');

	}

	public function testEmitClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->close();

		$this->emitSale(1101, 601);

		$this->assertEquals(0, $this->countNotifications($this->eUserAdmin), 'sans l\'offre, la commande n\'est pas émise');

	}

	/**
	 * La porte est lue à l'émission et à la lecture, pas au traitement de la file (R1) : une tâche émise avec l'offre
	 * et traitée après sa fin écrit sa ligne, que la liste et la cloche masquent, et qui revient à la reprise. Ce cas
	 * rougit si la porte revient dans `isReceivable()`, le traitement jetant alors la tâche.
	 */
	public function testTreatAfterClose(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->describe(fn(\structure\Structure $eStructure, ?int $reference) => new Notification([
			'group' => 602,
			'content' => [
				'customer' => 'zzTest client '.$reference,
				'shop' => 'zzTest boutique',
				'deliveryDate' => \Clock::date(),
				'amount' => 10.0,
				'saleType' => \selling\Sale::PRIVATE
			]
		]));

		NotificationLib::emit($this->eStructure, \shop\NotificationLib::SALE, 1102);

		$this->close();

		\queue\QueueLib::run(NotificationLib::getAction(\shop\NotificationLib::SALE));

		$this->assertEquals(1, $this->countNotifications($this->eUserAdmin), 'la tâche émise avec l\'offre écrit sa ligne');
		$this->assertEquals(0, $this->countVisible(), 'la liste masque la ligne hors de l\'offre');
		$this->assertEquals(0, NotificationLib::countUnseen($this->eStructure, [$this->eUserAdmin['id']])[$this->eUserAdmin['id']], 'la cloche ne compte pas ce que la liste masque');

		$this->open();

		$this->assertEquals(1, $this->countVisible(), 'la ligne revient à la reprise de l\'offre');
		$this->assertEquals(1, NotificationLib::countUnseen($this->eStructure, [$this->eUserAdmin['id']])[$this->eUserAdmin['id']], 'et la cloche la compte');

	}

	private function countVisible(): int {

		return NotificationLib::getByStructure($this->eStructure, $this->eUserAdmin)
			->find(fn(Notification $eNotification) => $eNotification['source'] === NULL)
			->count();

	}

	private function close(): void {
		NotificationSetting::$pilotage = fn(\structure\Structure $eStructure): bool => FALSE;
	}

	private function open(): void {
		NotificationSetting::$pilotage = fn(\structure\Structure $eStructure): bool => TRUE;
	}

	private static function getStructure(string $type, ?string $communityType = NULL): \structure\Structure {

		return new \structure\Structure([
			'id' => 1,
			'type' => $type,
			'communityType' => $communityType
		]);

	}

}
?>
