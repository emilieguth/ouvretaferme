<?php
namespace proof;

/**
 * Le tiers des écritures d'une opération bancaire rattachée à coup quasi sûr (lot tiers-par-operation,
 * décidé le 2026-11-06 : au moindre doute, on n'enregistre pas l'information et on la signale). Le
 * montant au centime, la date à sept jours de la pièce ou de son échéance et le numéro de la pièce dans
 * le libellé font comprendre que les écritures nomment son fournisseur : leur tiers comble celui du
 * justificatif qui n'en a pas (R-61). Il ne remplace jamais un tiers, ne s'écrit pas quand plusieurs
 * tiers se partagent les écritures ou quand le SIREN ou le numéro de TVA de la pièce le contredit, et
 * la fiche montre alors le tiers des écritures (`WritingLib::getThirdPartiesByCashflow()`).
 *
 * Lancement : dev/test package=proof file=ThirdPartyCashflow
 */
class ThirdPartyCashflowTest extends ProofFixtureTest {

	const NUMBER = 'FA-2026-0412';

	public function setUp(): void {

		parent::setUp();

		$this->connectAuthor();

	}

	public function testFillsTheMissingThirdParty(): void {

		$eThirdParty = $this->createThirdPartyByName('Fournil des Courtils '.uniqid());

		$eProof = $this->read();
		$eCashflow = $this->createPaid(42.0, 'PRLV FOURNIL '.self::NUMBER, [$eThirdParty]);

		$this->attachCashflow($eProof, $eCashflow)->validate();

		$eProof = $this->reload($eProof);

		$this->assertTrue($eProof['thirdParty']->is($eThirdParty), 'le tiers des écritures comble celui de la pièce');
		$this->assertFalse($eProof['edited']->value(Proof::THIRD_PARTY), 'sans marque de correction, il n\'a pas été choisi sur la fiche');
		$this->assertEquals([$eThirdParty['id']], WritingLib::getThirdPartiesByCashflow($eProof)->getIds(), 'la fiche lit le même tiers, qu\'elle ne signale pas puisque c\'est le sien');

	}

	public function testOnlyAQuasiSurePaymentNamesTheThirdParty(): void {

		$date = $this->getDate();

		$cases = [
			'un numéro de trois caractères, qu\'un libellé porte par hasard' => [['number' => 'A12'], 42.0, 'PRLV FOURNIL A12', $date, FALSE],
			'un numéro pris dans un nombre plus long' => [['number' => '2603'], 42.0, 'PRLV FOURNIL 12603271', $date, FALSE],
			'un centime d\'écart' => [[], 42.01, 'PRLV FOURNIL '.self::NUMBER, $date, FALSE],
			'huit jours après la pièce' => [[], 42.0, 'PRLV FOURNIL '.self::NUMBER, $this->addDays($date, 8), FALSE],
			'sept jours après la pièce' => [[], 42.0, 'PRLV FOURNIL '.self::NUMBER, $this->addDays($date, 7), TRUE],
			'sept jours avant la pièce' => [[], 42.0, 'PRLV FOURNIL '.self::NUMBER, $this->addDays($date, -7), TRUE],
			'le jour de l\'échéance, un mois après la pièce' => [['nature' => Proof::INVOICE, 'dueDate' => $this->addDays($date, 30)], 42.0, 'PRLV FOURNIL '.self::NUMBER, $this->addDays($date, 30), TRUE],
			'la date d\'achat du libellé, l\'opération débitée dix jours après' => [[], 42.0, 'CB FOURNIL '.date('d/m', strtotime($date)).' '.self::NUMBER, $this->addDays($date, 10), TRUE],
		];

		foreach($cases as $case => [$values, $amount, $memo, $dateCashflow, $isFilled]) {

			$eThirdParty = $this->createThirdPartyByName('Fournil '.uniqid());

			$eProof = $this->read($values);
			$eCashflow = $this->createPaid($amount, $memo, [$eThirdParty], $dateCashflow);

			$this->attachCashflow($eProof, $eCashflow)->validate();

			$this->assertEquals($isFilled, $this->reload($eProof)['thirdParty']->is($eThirdParty), $case);

		}

	}

	public function testNeverReplacesAThirdParty(): void {

		$eThirdPartyRead = $this->createThirdPartyByName('Starter du décor '.uniqid());
		$eThirdParty = $this->createThirdPartyByName('Voltz du décor '.uniqid());

		$eProof = $this->read(['thirdParty' => $eThirdPartyRead]);
		$eCashflow = $this->createPaid(42.0, 'PRLV VOLTZ '.self::NUMBER, [$eThirdParty]);

		$this->attachCashflow($eProof, $eCashflow)->validate();

		$eProof = $this->reload($eProof);

		$this->assertTrue($eProof['thirdParty']->is($eThirdPartyRead), 'le tiers de la lecture reste, le tiers d\'un justificatif rattaché ne se corrige plus');
		$this->assertEquals([$eThirdParty['id']], WritingLib::getThirdPartiesByCashflow($eProof)->getIds(), 'la fiche montre le tiers des écritures, qui n\'est pas le sien');

	}

	public function testSeveralThirdPartiesWriteNothing(): void {

		$eThirdParty = $this->createThirdPartyByName('Fournil du décor '.uniqid());
		$eThirdPartyOther = $this->createThirdPartyByName('Meunerie du décor '.uniqid());

		$eProof = $this->read();
		$eCashflow = $this->createPaid(42.0, 'PRLV FOURNIL '.self::NUMBER, [$eThirdParty, $eThirdPartyOther]);

		$this->attachCashflow($eProof, $eCashflow)->validate();

		$eProof = $this->reload($eProof);

		$this->assertTrue($eProof['thirdParty']->empty(), 'deux tiers dans les écritures : aucun ne s\'écrit');
		$this->assertEquals([$eThirdParty['id'], $eThirdPartyOther['id']], WritingLib::getThirdPartiesByCashflow($eProof)->getIds(), 'la fiche les nomme tous les deux, par ordre de nom');

	}

	public function testTheSirenContradicts(): void {

		$siren = $this->getSiren();

		// Le tiers des écritures porte un autre SIREN que celui de la pièce
		$eThirdParty = $this->createThirdPartyByName('Fournil au SIREN contraire '.uniqid(), $this->getSiren());
		$this->assertFilled(FALSE, ['siren' => $siren], $eThirdParty, 'un tiers dont le SIREN n\'est pas celui de la pièce');

		// Un autre tiers porte le SIREN de la pièce
		$eThirdParty = $this->createThirdPartyByName('Fournil sans SIREN '.uniqid());
		$this->createThirdPartyByName('Fournil au SIREN de la pièce '.uniqid(), $siren);
		$this->assertFilled(FALSE, ['siren' => $siren], $eThirdParty, 'un tiers sans SIREN quand un autre porte celui de la pièce');

		// Le SIREN tiré d'un numéro de TVA français, contraire au SIRET du tiers
		$sirenOther = $this->getSiren();
		$eThirdParty = $this->createThirdPartyByName('Fournil au SIRET contraire '.uniqid(), siret: $this->getSiren().'00017');
		$this->assertFilled(FALSE, ['vatNumber' => ReadLib::getVatNumberBySiren($sirenOther)], $eThirdParty, 'un tiers dont le SIRET contredit le SIREN du numéro de TVA lu');

		// Personne ne porte le SIREN de la pièce : rien ne contredit
		$eThirdParty = $this->createThirdPartyByName('Fournil libre '.uniqid());
		$this->assertFilled(TRUE, ['siren' => $this->getSiren()], $eThirdParty, 'un tiers sans SIREN quand personne ne porte celui de la pièce');

		// Le SIREN de la pièce est celui du tiers
		$siren = $this->getSiren();
		$eThirdParty = $this->createThirdPartyByName('Fournil au même SIREN '.uniqid(), $siren);
		$this->assertFilled(TRUE, ['siren' => $siren], $eThirdParty, 'un tiers qui porte le SIREN de la pièce');

		// Un SIREN à clé fausse vaut non lu
		$eThirdParty = $this->createThirdPartyByName('Fournil au SIREN mal lu '.uniqid(), $this->getSiren());
		$this->assertFilled(TRUE, ['siren' => $this->getSirenWrong($this->getSiren())], $eThirdParty, 'un SIREN à clé fausse ne contredit rien');

	}

	public function testTheVatNumberContradicts(): void {

		$eThirdParty = $this->createThirdPartyByName('Bäckerei du décor '.uniqid(), vatNumber: 'DE123456789');
		$this->assertFilled(FALSE, ['vatNumber' => 'DE987654321'], $eThirdParty, 'un numéro de TVA lu autre que celui du tiers');

		$eThirdParty = $this->createThirdPartyByName('Bäckerei au même numéro '.uniqid(), vatNumber: 'DE123456789');
		$this->assertFilled(TRUE, ['vatNumber' => 'DE123456789'], $eThirdParty, 'le numéro de TVA du tiers');

	}

	public function testTheStructureNumbersContradictNothing(): void {

		$sirenStructure = $this->getSiren();
		$vatNumber = ReadLib::getVatNumberBySiren($sirenStructure);

		// Sans build(), comme `setStructureHasVat()` : le numéro de la structure se saisit dans sa
		// configuration, dont le formulaire n'est pas l'objet de ce cas
		\structure\Configuration::model()->whereStructure($this->eStructure)->update(['vatNumber' => $vatNumber]);
		\structure\ConfigurationLib::forget($this->eStructure);

		// La lecture prend parfois l'acheteur pour le vendeur : son numéro ne désigne pas le tiers
		$eThirdParty = $this->createThirdPartyByName('Fournil acheteur '.uniqid(), $this->getSiren());
		$this->assertFilled(TRUE, ['siren' => $sirenStructure, 'vatNumber' => $vatNumber], $eThirdParty, 'le SIREN et le numéro de TVA de la structure ne contredisent pas le tiers des écritures');

	}

	public function testTheThirdPartyRemovedByHandStaysRemoved(): void {

		$eThirdParty = $this->createThirdPartyByName('Fournil retiré '.uniqid());

		$eProof = $this->read();
		$eProof['edited']->value(Proof::THIRD_PARTY, TRUE);
		ProofLib::update($eProof, ['edited']);

		$eCashflow = $this->createPaid(42.0, 'PRLV FOURNIL '.self::NUMBER, [$eThirdParty]);

		$this->attachCashflow($eProof, $eCashflow)->validate();

		$eProof = $this->reload($eProof);

		$this->assertTrue($eProof['thirdParty']->empty(), 'l\'absence choisie sur la fiche reste');
		$this->assertEquals([$eThirdParty['id']], WritingLib::getThirdPartiesByCashflow($eProof)->getIds(), 'la fiche montre le tiers des écritures');

	}

	public function testAGroupOfWritingsFollowsTheSameDoubt(): void {

		$siren = $this->getSiren();
		$eThirdParty = $this->createThirdPartyByName('Fournil du groupe '.uniqid(), $this->getSiren());

		$eProof = $this->read(['siren' => $siren]);

		$this->attachOperation($eProof, $this->createPurchaseGroup(42.0, $eThirdParty))->validate();

		$this->assertTrue($this->reload($eProof)['thirdParty']->empty(), 'R-61 : le tiers d\'un groupe que le SIREN de la pièce contredit ne s\'écrit pas');

		$eThirdParty = $this->createThirdPartyByName('Fournil du groupe sans SIREN '.uniqid());
		$eProof = $this->read(['siren' => $this->getSiren()]);

		$this->attachOperation($eProof, $this->createPurchaseGroup(42.0, $eThirdParty))->validate();

		$this->assertTrue($this->reload($eProof)['thirdParty']->is($eThirdParty), 'R-61 : sans contradiction, il comble toujours');

	}

	/** Un justificatif lu, payé par une opération quasi sûre dont les écritures nomment `$eThirdParty`. */
	private function assertFilled(bool $isFilled, array $values, \thirdParty\ThirdParty $eThirdParty, string $case): void {

		$eProof = $this->read($values);
		$eCashflow = $this->createPaid(42.0, 'PRLV FOURNIL '.self::NUMBER, [$eThirdParty]);

		$this->attachCashflow($eProof, $eCashflow)->validate();

		$this->assertEquals($isFilled, $this->reload($eProof)['thirdParty']->is($eThirdParty), $case);

	}

	/**
	 * Un justificatif lu, une facture d'achat de 42 € au numéro `NUMBER`, sans tiers sauf dans `$values`.
	 * Posé sans `build()`, comme `ReadLib::write()` qui écrit ce que la lecture a relevé.
	 */
	private function read(array $values = []): Proof {

		$eProof = $this->depositOk();

		$values += [
			'reading' => Proof::READ,
			'direction' => Proof::IN,
			'nature' => Proof::RECEIPT,
			'number' => self::NUMBER,
			'date' => $this->getDate(),
			'dueDate' => NULL,
			'amount' => 42.0,
			'siren' => NULL,
			'vatNumber' => NULL,
			'thirdParty' => new \thirdParty\ThirdParty(),
		];

		foreach($values as $property => $value) {
			$eProof[$property] = $value;
		}

		ProofLib::update($eProof, array_keys($values));

		return $this->reload($eProof);

	}

	/** Une opération bancaire de débit dont les écritures, un groupe par tiers, portent chacune son tiers. */
	private function createPaid(float $amount, string $memo, array $thirdParties, string $date = ''): \bank\Cashflow {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, $memo, $date ?: $this->getDate());

		foreach($thirdParties as $eThirdParty) {
			$this->linkCashflow($eCashflow, $this->createPurchaseGroup(round($amount / count($thirdParties), 2), $eThirdParty));
		}

		return $eCashflow;

	}

	/** Trois semaines dans l'exercice du décor, pour qu'une opération une semaine avant y tombe encore. */
	private function getDate(): string {
		return $this->addDays($this->getFinancialYear()['startDate'], 21);
	}

	private function addDays(string $date, int $days): string {
		return date('Y-m-d', strtotime($date.' '.($days < 0 ? '-' : '+').abs($days).' days'));
	}

}
?>
