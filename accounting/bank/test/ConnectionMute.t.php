<?php
namespace bank;

/**
 * Ce qui autorise le produit à dire « la connexion à votre compte bancaire ne fonctionne plus ».
 *
 * La phrase est lourde de conséquences : elle pousse l'utilisateur vers une reconnexion, qu'Enable
 * Banking facture. Elle repose sur une seule mesure, le silence, parce que ni le statut de session
 * ni les codes d'erreur ne sont exploitables (cf. l'en-tête de bank/configure/diagnostic).
 *
 * Deux défauts mesurés le 12/09/2026 sur une structure, tous deux invisibles depuis l'écran :
 *
 *  · le signe de vie était le premier renseigné des trois et non le plus récent, si bien qu'un
 *    import OFX manuel du 16/08 passait devant une reconnexion du 09/09 et que le compte était
 *    déclaré perdu trois jours après avoir été remis en route ;
 *  · l'import pris en compte était le dernier toutes sources confondues, donc un fichier déposé à
 *    la main faisait preuve de vie pour une connexion Enable Banking qui, elle, ne donnait rien.
 *
 * Aucun appel réseau ici : isConnectionMute() ne lit que l'élément et l'import qu'on lui passe.
 *
 * Lancement : dev/test package=bank file=ConnectionMute
 */
class ConnectionMuteTest extends \account\AccountingTest {

	private function daysAgo(int $days): string {
		return date('Y-m-d H:i:s', strtotime($days.' days ago'));
	}

	/**
	 * Un compte connecté, dont on choisit chaque signe de vie.
	 */
	private function getBankAccount(?string $connectedAt = NULL, ?string $balanceLastUpdate = NULL): BankAccount {

		return new BankAccount([
			'enableBankingAccountId' => 'compte-de-test',
			'enableBankingConnectedAt' => $connectedAt,
			'enableBankingBalanceLastUpdate' => $balanceLastUpdate,
		]);

	}

	public function testAccountWithoutConnectionIsNeverMute(): void {

		$eBankAccount = new BankAccount(['enableBankingAccountId' => NULL]);

		$this->assertFalse(
			BankAccountLib::isConnectionMute($eBankAccount, new Import()),
			'un compte sans connexion Enable Banking ne peut pas être déclaré muet'
		);

	}

	public function testFreshBalanceKeepsTheAccountAlive(): void {

		$eBankAccount = $this->getBankAccount($this->daysAgo(60), $this->daysAgo(1));

		$this->assertFalse(
			BankAccountLib::isConnectionMute($eBankAccount, new Import()),
			'un solde réécrit hier prouve que la connexion répond'
		);

	}

	public function testOldBalanceAndNoImportIsMute(): void {

		$eBankAccount = $this->getBankAccount($this->daysAgo(60), $this->daysAgo(30));

		$this->assertTrue(
			BankAccountLib::isConnectionMute($eBankAccount, new Import()),
			'sans aucun signe de vie depuis 30 jours, la connexion est perdue'
		);

	}

	/**
	 * Le cas mesuré : une reconnexion du jour derrière un import vieux d'un mois. La connexion
	 * est le signe de vie le plus récent, elle doit l'emporter.
	 */
	public function testRecentConnectionWinsOverAnOldImport(): void {

		$eBankAccount = $this->getBankAccount($this->daysAgo(1));
		$eImport = new Import(['processedAt' => $this->daysAgo(30), 'source' => Import::ENABLE_BANKING]);

		$this->assertFalse(
			BankAccountLib::isConnectionMute($eBankAccount, $eImport),
			'une connexion établie hier ne peut pas être muette, quel que soit l\'âge du dernier import'
		);

	}

	/**
	 * Pendant du précédent : le test ne vaut que s'il sait aussi déclarer muette une connexion
	 * ancienne dont rien n'a bougé depuis. Sans ce cas, prendre le maximum de trois dates passerait
	 * un contrôle qui rendrait toujours FALSE.
	 */
	public function testOldConnectionWithNothingSinceIsMute(): void {

		$eBankAccount = $this->getBankAccount($this->daysAgo(30));
		$eImport = new Import(['processedAt' => $this->daysAgo(30), 'source' => Import::ENABLE_BANKING]);

		$this->assertTrue(
			BankAccountLib::isConnectionMute($eBankAccount, $eImport),
			'une connexion de 30 jours sans le moindre import depuis est bien muette'
		);

	}

	public function testImportOfTheDayKeepsTheAccountAlive(): void {

		$eBankAccount = $this->getBankAccount($this->daysAgo(60));
		$eImport = new Import(['processedAt' => $this->daysAgo(0), 'source' => Import::ENABLE_BANKING]);

		$this->assertFalse(
			BankAccountLib::isConnectionMute($eBankAccount, $eImport),
			'un import abouti aujourd\'hui prouve que la connexion répond'
		);

	}

	/**
	 * L'autre moitié du défaut : c'est l'appelant qui doit n'apporter que des imports Enable
	 * Banking. Un OFX déposé à la main ne dit rien de l'état de la connexion, et le sélecteur doit
	 * l'écarter — sinon isConnectionMute() le prendra pour un signe de vie sans pouvoir le savoir.
	 */
	public function testTheAccountSelectorIgnoresManualImports(): void {

		$eBankAccount = new BankAccount([
			'description' => 'Compte de test des imports muets',
			'accountNumber' => 512,
			'status' => BankAccount::ACTIVE,
		]);

		BankAccountLib::create($eBankAccount);

		$eImportOfx = new Import([
			'filename' => 'releve-manuel.ofx',
			'account' => $eBankAccount,
			'source' => Import::OFX,
			'startDate' => $this->daysAgo(40),
			'endDate' => $this->daysAgo(35),
			'processedAt' => $this->daysAgo(35),
			'status' => Import::FULL,
			'result' => [],
		]);

		Import::model()->insert($eImportOfx);

		$this->assertTrue(
			ImportLib::getLastByAccount($eBankAccount)->notEmpty(),
			'sans filtre, le sélecteur rend bien l\'import manuel : le cas testé ci-dessous existe'
		);

		$this->assertTrue(
			ImportLib::getLastByAccount($eBankAccount, Import::ENABLE_BANKING)->empty(),
			'filtré sur Enable Banking, un import OFX ne doit pas servir de preuve de vie'
		);

	}

}
?>
