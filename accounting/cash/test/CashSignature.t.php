<?php
namespace cash;

/**
 * La signature d'une ligne de caisse validée porte les valeurs que la ligne garde (CGI, art. 286, I, 3° bis) :
 * le dernier maillon de sa chaîne se recalcule depuis la ligne telle qu'en base, solde et position compris.
 *
 * Elle signe aussi la ligne à sa création et à chaque modification : la chaîne porte toutes les valeurs que la ligne
 * a eues, pas seulement la dernière.
 *
 * Relevé par lecture le 13/10/2026 (inventaire de conformité, A2) : les validations du brouillard
 * signaient au passage du statut, avant que validateInternal() écrive le solde et la position, que
 * getSignatureData() signe aussi.
 */
class CashSignatureTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function testValidateUntilDateSignsTheFinalLine(): void {

		$date = CashUi::getFirstDate();
		$eRegister = $this->createRegisterOpen(100.0);

		$eCash = $this->createCash($eRegister, $date, 50.0);

		CashLib::validateUntilDate($eRegister, $date);

		$this->assertSignatureMatches($eCash);

	}

	/**
	 * Cas du 13/10/2026 en dev (structure 7, ligne 2073) : 433,23 - 210,00 cumulés en float signaient
	 * 223.23000000000002, et la ligne relue porte 223,23.
	 */
	public function testFloatBalanceIsSignedRounded(): void {

		$date = CashUi::getFirstDate();
		$eRegister = $this->createRegisterOpen(0.1);

		$eCash = $this->createCash($eRegister, $date, 0.2);

		CashLib::validateUntilDate($eCash['register'], $eCash['date']);

		$this->assertSignatureMatches($eCash);

	}

	/**
	 * Une ligne est signée dès sa création, brouillon compris : la chaîne doit couvrir ce que la ligne a
	 * été avant sa validation.
	 */
	public function testCreateSignsTheLine(): void {

		$eRegister = $this->createRegisterOpen(100.0);

		$eCash = $this->createCash($eRegister, CashUi::getFirstDate(), 40.0);

		$this->assertEquals(Cash::DRAFT, CashLib::getById($eCash['id'])['status'], 'la ligne reste en brouillon');
		$this->assertLastSignatureMatches($eCash);

	}

	public function testUpdateSignsTheLine(): void {

		$eRegister = $this->createRegisterOpen(100.0);

		$eCash = $this->createCash($eRegister, CashUi::getFirstDate(), 40.0);
		$eCash['description'] = 'Vente du marché corrigée';

		CashLib::update($eCash, ['description']); // Sans build() : la saisie de la description n'est pas ce que le cas éprouve, seulement que la ligne modifiée est signée de nouveau.

		$this->assertEquals('Vente du marché corrigée', CashLib::getSignatureData(CashLib::getById($eCash['id']))['description'], 'la modification est en base');
		$this->assertLastSignatureMatches($eCash);

	}

	private function assertSignatureMatches(Cash $eCash): void {

		$eCashStored = CashLib::getById($eCash['id']);

		$this->assertEquals(Cash::VALID, $eCashStored['status'], 'la ligne est validée');
		$this->assertTrue($eCashStored['position'] > 0, 'et porte sa position dans le cahier');

		$this->assertLastSignatureMatches($eCash);

	}

	private function createCash(Register $eRegister, string $date, float $amount): Cash {

		$eCash = new Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => Cash::CREDIT,
			'source' => Cash::SELL_MANUAL,
			'amountIncludingVat' => $amount,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
		]);

		CashLib::create($eCash);

		return $eCash;

	}

}
?>
