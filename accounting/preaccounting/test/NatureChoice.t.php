<?php
namespace preaccounting;

/**
 * Le compte choisi pour un rang, cliqué sous son champ ou tapé dedans (R16, R18, R25, R28), rejoué par le
 * Lib que `doChooseAccount` appelle (`purchase.p.php`) : ce que le choix écrit sur la ligne, et ce que la
 * structure en apprend.
 *
 * Lancement : dev/test package=preaccounting file=NatureChoice
 */
class NatureChoiceTest extends NatureFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F8;

	private \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		// createdBy de l'historique est un SPECIAL(user), lu sur l'utilisateur connecté
		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get());

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	/** R28 : un compte choisi garde la nature montrée, et s'écrit dans l'historique comme un compte changé. */
	public function testChooseAccountKeepsNature(): void {

		$siren = $this->getSiren();

		$eDictionaryItem = $this->createItem($siren, 'Abonnement fibre', NULL, NULL, decided: \company\NatureLib::TELECOM_INTERNET);

		[$eLine, $eItemMissing] = $this->getLineToChoose($siren, 'Abonnement fibre', 30.0);

		$this->assertEquals(PurchaseLib::TO_CHOOSE, $eItemMissing['state'], 'sous la nature tranchée par l\'équipe, le compte se clique');
		$this->assertFalse(in_array('6064', $eItemMissing['proposal']['accountNumbers'], TRUE), 'le décor met un autre compte à cliquer');

		PurchaseLib::chooseAccount($this->getStructureLoaded(), $eLine, $eItemMissing, '6064');

		$eLineWritten = \invoicing\Line::model()
			->select(['accountNumber', 'dictionaryNature'])
			->whereId($eLine['id'])
			->get();

		$this->assertEquals('6064', $eLineWritten['accountNumber']);
		$this->assertEquals(\company\NatureLib::TELECOM_INTERNET, $eLineWritten['dictionaryNature'], 'la nature reste celle qui était montrée');

		$this->assertEquals([\company\DictionaryItemHistory::ACCOUNT], $this->getHistoryActions($eDictionaryItem));
		$this->assertEquals('6064', $this->getNatureAccount(\company\NatureLib::TELECOM_INTERNET)['accountNumber'], 'R18 : hors des comptes de la nature, il devient celui de la structure');

	}

	/**
	 * R25 : choisir le compte proposé vaut acceptation. Sous la nature tranchée par l'équipe, seul le compte que la
	 * structure a choisi pour la nature (R18) s'écrit d'office.
	 */
	public function testChooseProposedAccountAccepts(): void {

		$siren = $this->getSiren();

		$eDictionaryItem = $this->createItem($siren, 'Abonnement fibre', NULL, NULL, decided: \company\NatureLib::TELECOM_INTERNET);

		\company\NatureAccountLib::synchronizeAccount($this->eStructure, \company\NatureLib::TELECOM_INTERNET, '6064');

		[$eLine, $eItemMissing] = $this->getLineToChoose($siren, 'Abonnement fibre', 30.0);

		$accountNumber = $eItemMissing['proposal']['accountNumber'];

		$this->assertEquals('6064', $accountNumber, 'contrôle du contrôle : le compte de la structure est proposé');

		PurchaseLib::chooseAccount($this->getStructureLoaded(), $eLine, $eItemMissing, $accountNumber);

		$eLineWritten = \invoicing\Line::model()
			->select(['accountNumber', 'proposedAccountNumber', 'dictionaryNature'])
			->whereId($eLine['id'])
			->get();

		$this->assertEquals($accountNumber, $eLineWritten['accountNumber']);
		$this->assertEquals($accountNumber, $eLineWritten['proposedAccountNumber'], 'le compte proposé est gardé comme à l\'acceptation');
		$this->assertEquals(\company\NatureLib::TELECOM_INTERNET, $eLineWritten['dictionaryNature']);

		$this->assertEquals([\company\DictionaryItemHistory::ACCEPT], $this->getHistoryActions($eDictionaryItem));

	}

	/**
	 * R16 : un compte cliqué parmi ceux de la nature la suit sans devenir celui de la structure, et
	 * l'historique y lit un accord sur la nature.
	 */
	public function testChooseAccountInNature(): void {

		$siren = $this->getSiren();

		$eDictionaryItem = $this->createItem($siren, 'Ail vrac AB', NULL, NULL, decided: \company\NatureLib::PRODUITS_PRODUCTEURS);

		[$eLine, $eItemMissing] = $this->getLineToChoose($siren, 'Ail vrac AB', 28.0);

		$this->assertEquals('', $eItemMissing['proposal']['accountNumber'], 'contrôle du contrôle : sous la nature tranchée par l\'équipe, rien d\'office');
		$this->assertEquals('607', $eItemMissing['proposal']['accountNumbers'][0], 'contrôle du contrôle : le compte par défaut de la nature en tête, un autre que celui qu\'on clique');

		PurchaseLib::chooseAccount($this->getStructureLoaded(), $eLine, $eItemMissing, '60228');

		$this->assertEquals('60228', $this->getLineWritten($eLine)['accountNumber']);
		$this->assertTrue($this->getNatureAccount(\company\NatureLib::PRODUITS_PRODUCTEURS)->empty(), 'la structure ne retient aucun compte pour la nature');
		$this->assertEquals([\company\DictionaryItemHistory::ACCEPT], $this->getHistoryActions($eDictionaryItem));

	}

	/**
	 * Entre deux modèles en désaccord, un compte qui n'est qu'à l'une des deux natures la retient, et la
	 * même nature reprise sur une autre facture n'apprend rien de plus (CL-22).
	 */
	public function testChooseAccountDisagreement(): void {

		$siren = $this->getSiren();

		$eDictionaryItem = $this->createItem($siren, 'Ramette papier', \company\NatureLib::TELECOM_INTERNET, \company\NatureLib::FOURNITURES_BUREAU);

		$this->arbitrate([$eDictionaryItem['id'] => ['nature' => NULL, 'natures' => [\company\NatureLib::TELECOM_INTERNET, \company\NatureLib::FOURNITURES_BUREAU]]]);

		[$eLine, $eItemMissing] = $this->getLineToChoose($siren, 'Ramette papier', 12.0);

		$this->assertEquals(PurchaseLib::TO_CHOOSE, $eItemMissing['state'], 'deux modèles en désaccord');

		PurchaseLib::chooseAccount($this->getStructureLoaded(), $eLine, $eItemMissing, '6064');

		$eLineWritten = $this->getLineWritten($eLine);

		$this->assertEquals('6064', $eLineWritten['accountNumber']);
		$this->assertEquals(\company\NatureLib::FOURNITURES_BUREAU, $eLineWritten['dictionaryNature'], 'la nature que le compte désigne');
		$this->assertTrue($this->getNatureAccount(\company\NatureLib::FOURNITURES_BUREAU)->empty(), 'le compte est celui de la nature');
		$this->assertEquals([\company\DictionaryItemHistory::NATURE], $this->getHistoryActions($eDictionaryItem));

		[$eLine, $eItemMissing] = $this->getLineToChoose($siren, 'Ramette papier', 12.0);

		$this->assertEquals('6064', $eItemMissing['proposal']['accountNumber'], 'la structure retrouve la nature retenue');

		PurchaseLib::chooseAccount($this->getStructureLoaded(), $eLine, $eItemMissing, '6064');

		$this->assertEquals('6064', $this->getLineWritten($eLine)['accountNumber']);
		$this->assertEquals([\company\DictionaryItemHistory::NATURE], $this->getHistoryActions($eDictionaryItem), 'la nature déjà retenue ne compte qu\'une fois');

	}

	/**
	 * Un compte posté hors des classes que le champ ouvre est refusé avant toute écriture : sinon R18 en ferait
	 * le compte de la nature, proposé à chaque achat suivant.
	 */
	public function testChooseAccountOutsideClasses(): void {

		$siren = $this->getSiren();

		$this->createItem($siren, 'Abonnement fibre', NULL, NULL, decided: \company\NatureLib::TELECOM_INTERNET);

		foreach(['512', '626é', '6x'] as $accountNumber) {

			[$eLine, $eItemMissing] = $this->getLineToChoose($siren, 'Abonnement fibre', 30.0);

			$fw = new \FailWatch();

			try {
				PurchaseLib::chooseAccount($this->getStructureLoaded(), $eLine, $eItemMissing, $accountNumber);
			} catch(\FailAction) {
			}

			$this->assertTrue($fw->has('Line::accountNumber.classes'), $accountNumber.' est refusé');
			$this->assertEquals(NULL, $this->getLineWritten($eLine)['accountNumber'], $accountNumber.' ne s\'écrit pas');

		}

		$this->assertTrue($this->getNatureAccount(\company\NatureLib::TELECOM_INTERNET)->empty(), 'la nature n\'apprend rien');

	}

	/** La ligne du geste telle que `doChooseAccount` la charge, et son rang relu sur le mois avec son état. */
	private function getLineToChoose(string $siren, string $name, float $amount): array {

		$eInvoicing = $this->createInvoicingReceived($siren, [[$name, $amount]]);

		$eItemMissing = $this->getMissingRows($eInvoicing)->first();

		PurchaseLib::applyState($eItemMissing);

		$eLine = \invoicing\Line::model()
			->select(\invoicing\Line::getSelection() + ['invoicing' => ['id', 'seller' => ['id', 'siren']]])
			->whereId($eItemMissing['cLineCouple']->first()['id'])
			->get();

		return [$eLine, $eItemMissing];

	}

	private function getLineWritten(\invoicing\Line $eLine): \invoicing\Line {

		return \invoicing\Line::model()
			->select(['accountNumber', 'proposedAccountNumber', 'dictionaryNature'])
			->whereId($eLine['id'])
			->get();

	}

	private function getNatureAccount(string $nature): \company\NatureAccount {

		return \company\NatureAccount::model()
			->select(['accountNumber'])
			->whereStructure($this->eStructure)
			->whereNature($nature)
			->get();

	}

	private function getHistoryActions(\company\DictionaryItem $eDictionaryItem): array {

		return \company\DictionaryItemHistory::model()
			->select(['action'])
			->whereItem($eDictionaryItem)
			->whereStructure($this->eStructure)
			->sort(['id' => SORT_ASC])
			->getColumn('action');

	}

}
?>
