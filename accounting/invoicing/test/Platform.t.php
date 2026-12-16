<?php
namespace invoicing;

/**
 * La plateforme agréée vue de invoicing, sur une installation qui n'en déclare aucune : la copie publique
 * du logiciel, ou un processus de file qui tourne encore sur un `package.c.php` d'avant son
 * observateur. Les lectures rendent le vide, les écritures lèvent, les tâches de fond s'arrêtent sans
 * se reporter, et un event sortant attend sans qu'une tentative soit comptée.
 *
 * L'absence de plateforme se pose par réflexion sur le registre de PlatformLib et de PlatformUi : sur
 * ce poste, pdp le remplit. La déclaration de pdp elle-même s'éprouve dans pdp/test/Platform.t.php.
 *
 * Lancement : dev/test package=invoicing file=Platform
 */
class PlatformTest extends \account\AccountingTest {

	private const NUMBER = 'zzPlatformAi';

	public function setUp(): void {

		parent::setUp();

		new \ReflectionProperty(PlatformLib::class, 'platform')->setValue(NULL, []);
		new \ReflectionProperty(PlatformUi::class, 'platform')->setValue(NULL, []);

	}

	public function tearDown(): void {

		new \ReflectionProperty(PlatformLib::class, 'platform')->setValue(NULL, NULL);
		new \ReflectionProperty(PlatformUi::class, 'platform')->setValue(NULL, NULL);

		parent::tearDown();

	}

	private static function getOperations(): array {

		return array_fill_keys(PlatformLib::OPERATIONS, fn() => NULL);

	}

	private function assertRefused(array $declarations, string $message): void {

		try {
			PlatformLib::check($declarations);
			$this->assertTrue(FALSE, $message);
		} catch(\Exception) {
			$this->assertTrue(TRUE, $message);
		}

	}

	public function testCheck(): void {

		$this->assertEquals([], PlatformLib::check([]), 'aucune déclaration, aucune plateforme');
		$this->assertEquals(PlatformLib::OPERATIONS, array_keys(PlatformLib::check(['pdp' => self::getOperations()])), 'une déclaration complète est rendue telle quelle');

		$this->assertRefused(['pdp' => self::getOperations(), 'other' => self::getOperations()], 'deux plateformes sont refusées');
		$this->assertRefused(['pdp' => self::getOperations() + ['unknown' => fn() => NULL]], 'une opération inconnue est refusée');
		$this->assertRefused(['pdp' => ['getValidPartner' => 'intval'] + self::getOperations()], 'une opération qui n\'est pas une closure est refusée');

		$operations = self::getOperations();
		unset($operations['sendEvent']);
		$this->assertRefused(['pdp' => $operations], 'une opération manquante est refusée');

	}

	public function testReadsAreEmpty(): void {

		$this->assertFalse(PlatformLib::exists(), 'aucune plateforme');
		$this->assertFalse(PlatformLib::isConnected(), 'aucune connexion');
		$this->assertEquals(NULL, PlatformLib::getValidPartner(), 'aucun partenaire');
		$this->assertFalse(PlatformLib::isConnectedPartner(1), 'aucune facture ne vient de la connexion');
		$this->assertEquals(NULL, PlatformLib::getSynchronization(), 'aucune synchronisation');
		$this->assertEquals(NULL, PlatformLib::getDefaultAddress(), 'aucune adresse par défaut');
		$this->assertEquals([], PlatformLib::getAddressValues(), 'aucune adresse');
		$this->assertFalse(PlatformLib::hasRefusedAddress(), 'aucune adresse refusée');
		$this->assertFalse(PlatformLib::isOwnAddress('0000000001'), 'aucune adresse de la structure');
		$this->assertEquals(NULL, PlatformLib::getFirstConnectionDate(), 'aucune première connexion');
		$this->assertFalse(PlatformLib::isRequest('/pdp/'), 'aucune page de connecteur');
		$this->assertEquals(NULL, PlatformLib::getSandboxAddresses(), 'aucun bac à sable');
		$this->assertEquals(NULL, PlatformLib::getAddress(1), 'aucune adresse par son identifiant');
		$this->assertEquals(NULL, PlatformLib::getAddressByIdentifier('0000000001'), 'ni par sa valeur');
		$this->assertEquals(NULL, PlatformLib::getDefaultForSiren('123456789'), 'aucune adresse d\'annuaire');
		$this->assertEquals([NULL, NULL], PlatformLib::getFrenchDirectoryAddress('123456789', '0000000001'), 'aucune entrée de l\'annuaire français, comme sans jeton');
		$this->assertEquals(NULL, PlatformLib::getPeppolDirectoryAddress('0000000001'), 'aucune entrée de l\'annuaire PEPPOL');
		$this->assertFalse(PlatformLib::isPublicBeforeOpening('0224:123456789'), 'aucune adresse publique retenue');

		$address = '0000000001';
		$this->assertEquals(NULL, PlatformLib::checkDirectory('123456789', $address), 'aucun annuaire consulté');
		$this->assertEquals('0000000001', $address, 'l\'adresse reste telle quelle');

		PlatformLib::forget($this->eStructure);

		$this->assertEquals(NULL, PlatformUi::url($this->eStructure), 'aucun lien vers le connecteur');
		$this->assertEquals('', PlatformUi::getAddressForCopy(['id' => 1, 'identifier' => '0000000001', 'name' => NULL]), 'aucune adresse à copier');
		$this->assertEquals('', PlatformUi::noAddress(NULL, TRUE, TRUE), 'aucun bloc d\'adresse');
		$this->assertEquals('status', PlatformUi::getAddressPropertyLabel('status'), 'une propriété d\'adresse garde son nom');

	}

	public function testWritesAreRefused(): void {

		$eInvoicing = new Invoicing();

		$writes = [
			'synchronize' => fn() => PlatformLib::synchronize($this->eStructure, TRUE),
			'synchronizeWithValidToken' => fn() => PlatformLib::synchronizeWithValidToken($this->eStructure),
			'synchronizeWithoutFail' => fn() => PlatformLib::synchronizeWithoutFail($this->eStructure),
			'synchronizeInvoice' => fn() => PlatformLib::synchronizeInvoice($this->eStructure, 1),
			'sendEvent' => fn() => PlatformLib::sendEvent(1, InvoicingSetting::STATUS_APPROVED, [], NULL, NULL),
			'afterSendEvent' => fn() => PlatformLib::afterSendEvent($eInvoicing, InvoicingSetting::STATUS_APPROVED),
			'checkAddresses' => fn() => PlatformLib::checkAddresses(),
			'send' => fn() => PlatformLib::send(new \selling\Invoice(['structure' => $this->eStructure])),
			'synchronizeInvoicing' => fn() => PlatformLib::synchronizeInvoicing($eInvoicing),
			'setDefaultAddress' => fn() => PlatformLib::setDefaultAddress('0000000001'),
		];

		foreach($writes as $operation => $write) {

			try {
				$write();
				$this->assertTrue(FALSE, $operation.' lève sans plateforme');
			} catch(PlatformMissingException $e) {
				$this->assertEquals(500, $e->getCode(), $operation.' lève sans plateforme, sous le code d\'une installation mal câblée');
			}

		}

	}

	/**
	 * Le connecteur prend la connexion de la structure ouverte : une écriture pour une autre structure
	 * écrirait chez elle avec la connexion de celle-ci. La plateforme est posée par réflexion, chaque
	 * opération notant son appel.
	 */
	public function testOtherStructureIsRefused(): void {

		$called = [];
		$platform = [];

		foreach(PlatformLib::OPERATIONS as $operation) {
			$platform[$operation] = function() use($operation, &$called) {
				$called[] = $operation;
				return new Invoicing();
			};
		}

		// La relecture d'une facture rend aussi le code HTTP, que la façade sort du tableau
		$platform['synchronizeInvoice'] = function() use(&$called) {
			$called[] = 'synchronizeInvoice';
			return ['invoicing' => new Invoicing(), 'httpCode' => NULL];
		};

		new \ReflectionProperty(PlatformLib::class, 'platform')->setValue(NULL, $platform);

		$eStructureOther = new \structure\Structure(['id' => $this->eStructure['id'] + 1]);

		$writes = [
			'synchronize' => fn(\structure\Structure $eStructure) => PlatformLib::synchronize($eStructure, TRUE),
			'synchronizeWithValidToken' => fn(\structure\Structure $eStructure) => PlatformLib::synchronizeWithValidToken($eStructure),
			'synchronizeWithoutFail' => fn(\structure\Structure $eStructure) => PlatformLib::synchronizeWithoutFail($eStructure),
			'synchronizeInvoice' => fn(\structure\Structure $eStructure) => PlatformLib::synchronizeInvoice($eStructure, 1),
			'send' => fn(\structure\Structure $eStructure) => PlatformLib::send(new \selling\Invoice(['structure' => $eStructure])),
		];

		foreach($writes as $operation => $write) {

			try {
				$write($eStructureOther);
				$this->assertTrue(FALSE, $operation.' lève pour une autre structure');
			} catch(PlatformStructureException $e) {
				$this->assertEquals(500, $e->getCode(), $operation.' lève pour une autre structure, sous le code d\'une erreur de l\'appelant');
			}

			$write($this->eStructure);

		}

		$this->assertEquals(array_keys($writes), $called, 'seule la structure ouverte atteint la plateforme');

	}

	/**
	 * La plateforme rend l'adresse trouvée, que la façade pose dans la référence de l'appelant : les
	 * opérations relaient leurs arguments par valeur.
	 */
	public function testCheckDirectoryPosesTheAddress(): void {

		$found = '0225:123456789_COMPLETE';

		$platform = array_fill_keys(PlatformLib::OPERATIONS, fn() => NULL);
		$platform['checkDirectory'] = function(string $siren, string $address) use(&$found): ?string {
			return $found;
		};

		new \ReflectionProperty(PlatformLib::class, 'platform')->setValue(NULL, $platform);

		$address = '123456789';
		$this->assertTrue(PlatformLib::checkDirectory('123456789', $address), 'une adresse trouvée');
		$this->assertEquals('0225:123456789_COMPLETE', $address, 'est rendue dans la forme que l\'annuaire connaît');

		$found = NULL;

		$address = '123456789';
		$this->assertFalse(PlatformLib::checkDirectory('123456789', $address), 'une adresse introuvable ne l\'est pas');
		$this->assertEquals('123456789', $address, 'et reste telle que saisie');

	}

	public function testInvoicingIsNotFromConnectedPartner(): void {

		$eInvoicing = $this->createInvoicing(Invoicing::SYNCHRONIZED);

		$this->assertFalse($eInvoicing->isFromConnectedPartner(), 'sans plateforme, aucune facture ne vient de la connexion');
		$this->assertFalse($eInvoicing->acceptCashed(), 'ni ses gestes offerts');

	}

	/** La tâche se reporterait sans fin sur une facture incomplète que rien ne peut reprendre. */
	public function testSynchronizeTaskEnds(): void {

		$this->createInvoicing(Invoicing::WAITING);

		$this->assertTrue(InvoicingLib::whereNotSynchronized(Invoicing::model())->count() > 0, 'contrôle du contrôle : une facture reste à reprendre');

		try {
			InvoicingLib::synchronizeByTask(new \queue\Task(['reference' => $this->eStructure['id']]));
			$this->assertTrue(TRUE, 'la tâche de resynchronisation se termine sans se reporter');
		} catch(\queue\TaskPostponed) {
			$this->assertTrue(FALSE, 'la tâche de resynchronisation se termine sans se reporter');
		}

	}

	public function testRetryTaskEnds(): void {

		$eOutgoingEvent = $this->createOutgoingEvent($this->createInvoicing(Invoicing::SYNCHRONIZED));

		try {
			OutgoingEventLib::retryByTask(new \queue\Task(['reference' => $this->eStructure['id']]));
			$this->assertTrue(TRUE, 'la tâche de rejeu se termine sans se reporter');
		} catch(\queue\TaskPostponed) {
			$this->assertTrue(FALSE, 'la tâche de rejeu se termine sans se reporter');
		}

		$eOutgoingEventRead = $this->getOutgoingEvent($eOutgoingEvent);

		$this->assertEquals([OutgoingEvent::WAITING, 0, NULL], [$eOutgoingEventRead['status'], $eOutgoingEventRead['attempts'], $eOutgoingEventRead['lastError']], 'l\'event n\'est pas touché');

	}

	/** Aucun essai n'a lieu : l'event attend, sans tentative comptée, et l'alerte ne part qu'une fois. */
	public function testDispatchWaits(): void {

		$eOutgoingEvent = $this->createOutgoingEvent($this->createInvoicing(Invoicing::SYNCHRONIZED));

		$warnings = [];
		set_error_handler(function(int $errno, string $message) use(&$warnings) {
			$warnings[] = $message;
			return TRUE;
		});

		try {

			$this->assertFalse(OutgoingEventLib::dispatch($eOutgoingEvent, $this->eStructure), 'l\'event ne part pas');

			$eOutgoingEventRead = $this->getOutgoingEvent($eOutgoingEvent);

			$this->assertEquals([OutgoingEvent::WAITING, 0, NULL], [$eOutgoingEventRead['status'], $eOutgoingEventRead['attempts'], $eOutgoingEventRead['nextTryAt']], 'l\'event attend, sans tentative comptée ni nouvelle date');
			$this->assertTrue($eOutgoingEventRead['lastError'] !== NULL, 'l\'event retient pourquoi il attend');
			$this->assertEquals(1, count($warnings), 'l\'alerte part');

			OutgoingEventLib::dispatch($eOutgoingEventRead, $this->eStructure);

			$this->assertEquals(1, count($warnings), 'l\'alerte ne repart pas pour le même event');
			$this->assertEquals(0, $this->getOutgoingEvent($eOutgoingEvent)['attempts'], 'aucune tentative comptée au second passage');

		} finally {
			restore_error_handler();
		}

	}

	private function createInvoicing(string $status): Invoicing {

		$eInvoicing = new Invoicing([
			'partnerId' => random_int(900000000, 999999999),
			'partner' => 1,
			'direction' => Invoicing::OUT,
			'profile' => Invoicing::FINAL,
			'number' => self::NUMBER.'-'.random_int(1000, 9999),
			'type' => 380,
			'status' => $status,
			'pdpStatus' => InvoicingSetting::STATUS_SENT,
			'priceExcludingVat' => 100.0,
			'priceIncludingVat' => 120.0,
			'netPriceIncludingVat' => 120.0,
			'hasVat' => TRUE,
			'vat' => 20.0,
			'createdAt' => \Clock::datetime(),
		]);

		// Sans build() : `InvoicingLib` ne déclare aucune propriété de création, une facture électronique
		// est recopiée de la plateforme, jamais saisie.
		InvoicingLib::create($eInvoicing);

		return Invoicing::model()
			->select(['id', 'partner', 'direction', 'status', 'pdpStatus', 'pdpPaymentStatus', 'partnerId'])
			->whereId($eInvoicing['id'])
			->get();

	}

	private function createOutgoingEvent(Invoicing $eInvoicing): OutgoingEvent {

		// Insertion directe : OutgoingEventLib::save() lit le partenaire de la plateforme, qu'une
		// installation sans plateforme n'a pas, alors que l'event éprouvé est celui qu'une plateforme
		// a laissé en attente.
		$eOutgoingEvent = new OutgoingEvent([
			'invoicing' => $eInvoicing,
			'partner' => 1,
			'invoicingPartnerId' => $eInvoicing['partnerId'],
			'statusCode' => InvoicingSetting::STATUS_APPROVED,
			'options' => [],
			'status' => OutgoingEvent::WAITING,
			'attempts' => 0,
		]);

		OutgoingEvent::model()->insert($eOutgoingEvent);

		return $this->getOutgoingEvent($eOutgoingEvent);

	}

	private function getOutgoingEvent(OutgoingEvent $eOutgoingEvent): OutgoingEvent {

		return OutgoingEvent::model()
			->select(OutgoingEvent::getSelection())
			->whereId($eOutgoingEvent['id'])
			->get();

	}

}
?>
