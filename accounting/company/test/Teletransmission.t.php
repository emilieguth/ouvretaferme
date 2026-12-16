<?php
namespace company;

/**
 * La télétransmission vue du code ouvert, sur une installation qui ne déclare aucun répondant : la copie publique
 * du logiciel. Les écrans de l'envoi sont fermés et les lectures rendent le vide sur une base qui n'a jamais rien
 * envoyé ; sur une base qui porte la table des envois, une lecture qui garde une écriture lève (règle C).
 *
 * L'absence de répondant se pose par réflexion sur le registre de TeletransmissionLib et de TeletransmissionUi : sur
 * ce poste, edi les remplit. La présence de la table se pose de même, par structure. La déclaration de edi elle-même
 * s'éprouve dans edi/test/Teletransmission.t.php.
 *
 * Lancement : dev/test package=company file=Teletransmission
 */
class TeletransmissionTest extends \account\AccountingTest {

	public function setUp(): void {

		parent::setUp();

		new \ReflectionProperty(TeletransmissionLib::class, 'teletransmission')->setValue(NULL, []);
		new \ReflectionProperty(TeletransmissionUi::class, 'teletransmission')->setValue(NULL, []);
		new \ReflectionProperty(TeletransmissionLib::class, 'hasTableByStructure')->setValue(NULL, []);

	}

	public function tearDown(): void {

		new \ReflectionProperty(TeletransmissionLib::class, 'teletransmission')->setValue(NULL, NULL);
		new \ReflectionProperty(TeletransmissionUi::class, 'teletransmission')->setValue(NULL, NULL);
		new \ReflectionProperty(TeletransmissionLib::class, 'hasTableByStructure')->setValue(NULL, []);

		parent::tearDown();

	}

	private static function getOperations(): array {

		return array_fill_keys(TeletransmissionLib::OPERATIONS, fn() => NULL);

	}

	private function assertRefused(array $declarations, string $message): void {

		try {
			TeletransmissionLib::check($declarations);
			$this->assertTrue(FALSE, $message);
		} catch(\Exception) {
			$this->assertTrue(TRUE, $message);
		}

	}

	private function setTable(bool $hasTable): void {

		new \ReflectionProperty(TeletransmissionLib::class, 'hasTableByStructure')->setValue(NULL, [$this->eStructure['id'] => $hasTable]);

	}

	private function getGuardedReads(): array {

		$eFinancialYear = new \financialYear\FinancialYear(['id' => 1]);
		$eDeclaration = new \vat\Declaration(['id' => 1]);

		return [
			'getDeclarationSelection' => fn() => TeletransmissionLib::getDeclarationSelection(),
			'whereNotSent' => fn() => TeletransmissionLib::whereNotSent(new \vat\DeclarationModel()),
			'isPending' => fn() => TeletransmissionLib::isPending($eDeclaration, FALSE),
			'getSentDeclarations' => fn() => TeletransmissionLib::getSentDeclarations(FALSE),
			'countTaxReturnsByFinancialYear' => fn() => TeletransmissionLib::countTaxReturnsByFinancialYear(FALSE),
			'hasAny' => fn() => TeletransmissionLib::hasAny(FALSE),
			'hasForFinancialYear' => fn() => TeletransmissionLib::hasForFinancialYear($eFinancialYear, FALSE),
			'hasTaxReturnPending' => fn() => TeletransmissionLib::hasTaxReturnPending($eFinancialYear, FALSE),
		];

	}

	public function testCheck(): void {

		$this->assertEquals([], TeletransmissionLib::check([]), 'aucune déclaration, aucun répondant');
		$this->assertEquals(TeletransmissionLib::OPERATIONS, array_keys(TeletransmissionLib::check(['edi' => self::getOperations()])), 'une déclaration complète est rendue telle quelle');

		$this->assertRefused(['edi' => self::getOperations(), 'other' => self::getOperations()], 'deux répondants sont refusés');
		$this->assertRefused(['edi' => self::getOperations() + ['unknown' => fn() => NULL]], 'une opération inconnue est refusée');
		$this->assertRefused(['edi' => ['isOpen' => 'intval'] + self::getOperations()], 'une opération qui n\'est pas une closure est refusée');

		$operations = self::getOperations();
		unset($operations['hasAny']);
		$this->assertRefused(['edi' => $operations], 'une opération manquante est refusée');

		$this->assertEquals([], TeletransmissionUi::check([]), 'aucun rendu sans répondant');

		try {
			TeletransmissionUi::check(['edi' => ['urlVatSend' => fn() => NULL]]);
			$this->assertTrue(FALSE, 'un rendu incomplet est refusé');
		} catch(\Exception) {
			$this->assertTrue(TRUE, 'un rendu incomplet est refusé');
		}

	}

	/**
	 * Sans répondant, rien ne part aux impôts : les portes sont fermées, et un envoi au reste à payer inconnu ne
	 * repart pas.
	 */
	public function testGatesAreClosed(): void {

		$eDeclaration = new \vat\Declaration(['id' => 1]);

		$this->assertFalse(TeletransmissionLib::exists(), 'aucun répondant');
		$this->assertFalse(TeletransmissionLib::isOpen(), 'écrans de l\'envoi fermés');
		$this->assertFalse(TeletransmissionLib::isSendOpen(), 'envoi fermé');
		$this->assertFalse(TeletransmissionLib::hasActiveMandate(), 'aucun mandat');
		$this->assertTrue(TeletransmissionLib::hasPaidUnknown($eDeclaration), 'le reste à payer ferme l\'envoi');
		$this->assertEquals(NULL, TeletransmissionLib::getTaxReturnRof(new \account\Configuration(), 'BA'), 'aucune référence de liasse proposée');

		TeletransmissionLib::fillDeclarationTimeline($eDeclaration);

		$this->assertEquals(NULL, $eDeclaration['transmissionAnswer'], 'aucune réponse');
		$this->assertEquals(NULL, $eDeclaration['transmissionSentAt'], 'aucun envoi');
		$this->assertTrue($eDeclaration['eUserTransmissionSent']->empty(), 'personne n\'a envoyé');
		$this->assertEquals(NULL, $eDeclaration['transmissionAnsweredAt'], 'aucun jour de réponse');
		$this->assertEquals(NULL, $eDeclaration['transmissionLimit'], 'aucune échéance');
		$this->assertEquals(NULL, $eDeclaration['transmissionFailedType'], 'aucun échec');
		$this->assertFalse($eDeclaration['isTransmissionPaidUnknown'], 'aucun reste à payer inconnu');

		$this->assertEquals('', new TeletransmissionUi()->getDeclarationFailed($eDeclaration), 'aucun message d\'échec');
		$this->assertEquals(NULL, TeletransmissionUi::urlVatSend($this->eStructure, $eDeclaration), 'aucun lien vers la page d\'envoi');

		$eFinancialYear = new \financialYear\FinancialYear(['id' => 1]);

		$eDeposit = new \taxReturn\Deposit(['financialYear' => $eFinancialYear, 'eDepositCurrent' => new \taxReturn\Deposit()]);
		TeletransmissionLib::fillTaxReturnTransmissions($eDeposit);

		$this->assertEquals(TeletransmissionLib::getTaxReturnTransmissionsEmpty(), $eDeposit->extracts(array_keys(TeletransmissionLib::getTaxReturnTransmissionsEmpty())), 'aucune liasse partie');
		$this->assertEquals(NULL, TeletransmissionUi::urlTaxReturnSend($this->eStructure, $eFinancialYear), 'aucun lien vers la page d\'envoi de la liasse');

	}

	/**
	 * Une base qui n'a jamais rien envoyé : aucun envoi, et une déclaration se lit et s'efface comme sans
	 * télétransmission.
	 */
	public function testReadsAreEmptyWithoutTable(): void {

		$this->setTable(FALSE);

		$selection = TeletransmissionLib::getDeclarationSelection();
		$this->assertEquals(['hasTransmission', 'hasTransmissionPending'], array_keys($selection), 'les deux clés de la sélection');

		// Les deux clés se lisent sur n'importe quelle ligne : sans répondant, elles ne citent aucune table
		$eFinancialYear = \financialYear\FinancialYear::model()
			->select(['id'] + $selection)
			->get();

		if($this->assertDecorPresent($eFinancialYear->notEmpty(), 'un exercice sur la structure '.static::STRUCTURE) === FALSE) { return; }

		$this->assertFalse($eFinancialYear['hasTransmission'], 'aucun envoi lu');
		$this->assertFalse($eFinancialYear['hasTransmissionPending'], 'aucun envoi en attente lu');

		$eDeclaration = new \vat\Declaration(['id' => 1]);

		$mDeclaration = new \vat\DeclarationModel();
		$this->assertTrue(TeletransmissionLib::whereNotSent($mDeclaration) === $mDeclaration, 'aucun filtre posé');

		$this->assertFalse(TeletransmissionLib::isPending($eDeclaration, TRUE), 'aucun envoi en attente');
		$this->assertEquals([], TeletransmissionLib::getSentDeclarations(TRUE), 'aucune déclaration envoyée');
		$this->assertEquals([], TeletransmissionLib::countTaxReturnsByFinancialYear(TRUE), 'aucune liasse envoyée');
		$this->assertFalse(TeletransmissionLib::hasAny(TRUE), 'aucun envoi');
		$this->assertFalse(TeletransmissionLib::hasForFinancialYear(new \financialYear\FinancialYear(['id' => 1]), TRUE), 'aucun envoi sur l\'exercice');
		$this->assertFalse(TeletransmissionLib::hasTaxReturnPending(new \financialYear\FinancialYear(['id' => 1]), TRUE), 'aucune liasse en attente');

	}

	/**
	 * Règle C : une base qui porte la table des envois a pu envoyer, et ce qu'elle a envoyé se garde dix ans
	 * (R-15). Sans répondant, « aucun envoi » rouvrirait l'effacement d'une déclaration ou d'un exercice envoyés :
	 * chaque lecture qui garde une écriture lève. Les portes des écrans, elles, restent fermées sans lever.
	 */
	public function testReadsRefuseWithTable(): void {

		$this->setTable(TRUE);

		foreach($this->getGuardedReads() as $operation => $read) {

			try {
				$read();
				$this->assertTrue(FALSE, $operation.' lève sans répondant sur une base qui porte les envois');
			} catch(TeletransmissionMissingException $e) {
				$this->assertEquals(500, $e->getCode(), $operation.' lève sous le code d\'une installation mal câblée');
			}

		}

		$this->assertFalse(TeletransmissionLib::isOpen(), 'les écrans restent fermés sans lever');

	}

	/**
	 * La table se cherche dans la base de la structure connectée, une fois par structure : le décor de dev porte
	 * `ediTransmission`, et la lecture sans répondant lève sans que le test pose la réponse. Sans le package edi,
	 * qui la crée, comme dans la copie publique du dépôt, la base n'a pas la table et la lecture rend le vide.
	 */
	public function testTableIsReadOnTheConnectedBase(): void {

		$base = \financialYear\FinancialYear::model()->getDatabase();

		if(\Package::exists('edi') === FALSE) {

			$this->assertFalse(\data\SchemaLib::hasTable($base, TeletransmissionLib::TABLE), 'sans le package edi, pas de table des envois dans '.$base);
			$this->assertFalse(TeletransmissionLib::hasAny(FALSE), 'la lecture rend le vide sans lever');

			$memo = new \ReflectionProperty(TeletransmissionLib::class, 'hasTableByStructure')->getValue();
			$this->assertEquals([$this->eStructure['id'] => FALSE], $memo, 'la réponse est gardée pour la seule structure connectée');

			return;

		}

		if($this->assertDecorPresent(\data\SchemaLib::hasTable($base, TeletransmissionLib::TABLE), 'la table des envois dans '.$base) === FALSE) { return; }

		try {
			TeletransmissionLib::hasAny(FALSE);
			$this->assertTrue(FALSE, 'la lecture lève sur la base de dev');
		} catch(TeletransmissionMissingException) {
			$this->assertTrue(TRUE, 'la lecture lève sur la base de dev');
		}

		$memo = new \ReflectionProperty(TeletransmissionLib::class, 'hasTableByStructure')->getValue();
		$this->assertEquals([$this->eStructure['id'] => TRUE], $memo, 'la réponse est gardée pour la seule structure connectée');

	}

}
?>
