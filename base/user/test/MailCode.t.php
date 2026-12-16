<?php
namespace user;

/**
 * Le code envoyé par e-mail (`MailCodeLib`) : il sert une fois, au compte, à l'usage, à la référence et à la session
 * qui l'ont reçu, pendant dix minutes, en cinq essais au plus, comptés en base. La référence est un entier
 * quelconque : ce qu'elle désigne appartient à l'usage, qui la teste chez lui (`\portability\CodeTest`).
 *
 * Tout se joue sur deux comptes du décor (`\structure\FixtureLib`), dans une transaction annulée après chaque
 * méthode. En dev, `MailLib::send()` ne fait partir que les adresses de sa liste, dont celles du décor ne sont pas :
 * le test ne lit pas l'envoi.
 *
 * Lancement : dev/test package=user file=MailCode
 */
class MailCodeTest extends \dev\TransactionTest {

	const REFERENCE = 999999001;

	protected function getTransactionModel(): \ModuleModel {
		return MailCode::model();
	}

	public function setUp(): void {

		parent::setUp();

		\session\SessionLib::clean();

	}

	public function tearDown(): void {

		\session\SessionLib::clean();

		parent::tearDown();

	}

	public function testRightCodeServesOnce(): void {

		$eUser = $this->getUser();

		if($eUser->empty()) {
			return;
		}

		$eMailCode = $this->open($eUser);

		$this->assertTrue(password_verify($eMailCode['clearCode'], $this->reload($eMailCode)['code']), 'la base garde le code haché');

		$eMailCodePending = $this->getPending($eUser);

		$this->assertTrue($eMailCodePending->is($eMailCode), 'la session attend ce code');
		$this->assertTrue(MailCodeLib::verify($eMailCodePending, ChallengeUi::formatCode($eMailCode['clearCode'])), 'le code juste, écrit comme dans l\'e-mail, sert');
		$this->assertEquals(MailCode::USED, $this->reload($eMailCode)['closedBy'], 'et ferme la ligne');
		$this->assertTrue($this->getPending($eUser)->empty(), 'la session n\'attend plus rien');

		$fw = new \FailWatch();

		$this->assertFalse(MailCodeLib::verify($eMailCodePending, $eMailCode['clearCode']), 'le même code ne sert pas deux fois');
		$this->assertTrue($fw->has('MailCode::expired'));

	}

	/**
	 * Deux saisies parties ensemble lisent la même ligne ouverte : l'élément de la seconde, lu avant que la première
	 * ne la ferme, porte encore `closedAt` vide. Seul l'`UPDATE` borné en décide.
	 */
	public function testTwoConsumptionsOneServes(): void {

		$eUser = $this->getUser();

		if($eUser->empty()) {
			return;
		}

		$eMailCode = $this->open($eUser);

		$eMailCodeFirst = $this->getPending($eUser);
		$eMailCodeSecond = $this->getPending($eUser);

		$fw = new \FailWatch();

		$this->assertTrue(MailCodeLib::verify($eMailCodeFirst, $eMailCode['clearCode']), 'la première passe');
		$this->assertFalse(MailCodeLib::verify($eMailCodeSecond, $eMailCode['clearCode']), 'la seconde, sur la même ligne, ne passe pas');
		$this->assertTrue($fw->has('MailCode::expired'));

	}

	public function testFourWrongThenRightServes(): void {

		$eUser = $this->getUser();

		if($eUser->empty()) {
			return;
		}

		$eMailCode = $this->open($eUser);
		$wrong = $this->getWrong($eMailCode);

		$fw = new \FailWatch();

		for($i = 1; $i < ChallengeLib::MAX_FAILURES; $i++) {
			$this->assertFalse(MailCodeLib::verify($this->getPending($eUser), $wrong), 'le faux n° '.$i.' est refusé');
		}

		$this->assertTrue($fw->has('MailCode::code.invalid'));
		$this->assertFalse($fw->has('MailCode::exceeded'), 'quatre faux ne ferment pas');
		$this->assertTrue(MailCodeLib::verify($this->getPending($eUser), $eMailCode['clearCode']), 'le juste au cinquième essai sert');
		$this->assertEquals(MailCode::USED, $this->reload($eMailCode)['closedBy']);

	}

	/**
	 * Les essais se comptent sur la ligne, sans Redis : le même élément rejoué après la fermeture, comme une rafale
	 * de requêtes partie avant elle, ne gagne aucun essai.
	 */
	public function testFiveWrongClose(): void {

		$eUser = $this->getUser();

		if($eUser->empty()) {
			return;
		}

		$eMailCode = $this->open($eUser);
		$eMailCodePending = $this->getPending($eUser);
		$wrong = $this->getWrong($eMailCode);

		for($i = 1; $i < ChallengeLib::MAX_FAILURES; $i++) {
			MailCodeLib::verify($eMailCodePending, $wrong);
		}

		$fw = new \FailWatch();

		$this->assertFalse(MailCodeLib::verify($eMailCodePending, $wrong));
		$this->assertTrue($fw->has('MailCode::exceeded'), 'le cinquième faux ferme');
		$this->assertEquals(MailCode::FAILURES, $this->reload($eMailCode)['closedBy']);
		$this->assertEquals(ChallengeLib::MAX_FAILURES, $this->reload($eMailCode)['failures']);

		$fw = new \FailWatch();

		$this->assertFalse(MailCodeLib::verify($eMailCodePending, $eMailCode['clearCode']), 'le juste ne sert plus après la fermeture');
		$this->assertTrue($fw->has('MailCode::expired'));
		$this->assertEquals(ChallengeLib::MAX_FAILURES, $this->reload($eMailCode)['failures'], 'et ne compte aucun essai de plus');

	}

	public function testExpiredRefused(): void {

		$eUser = $this->getUser();

		if($eUser->empty()) {
			return;
		}

		$eMailCode = $this->open($eUser);
		$eMailCodePending = $this->getPending($eUser);

		MailCode::model()
			->whereId($eMailCode)
			->update(['expiresAt' => new \Sql('NOW() - INTERVAL 1 SECOND')]);

		$fw = new \FailWatch();

		$this->assertTrue($this->getPending($eUser)->empty(), 'la session n\'attend plus un code expiré');
		$this->assertFalse(MailCodeLib::verify($eMailCodePending, $eMailCode['clearCode']), 'un code expiré ne sert pas');
		$this->assertTrue($fw->has('MailCode::expired'));

	}

	/**
	 * Le code d'un autre compte, ou reçu par une autre session, ne se saisit pas : la session et le compte bornent la
	 * lecture comme l'écriture.
	 */
	public function testOtherAccountOrSessionRefused(): void {

		$eUser = $this->getUser();
		$eUserOther = $this->getOtherUser();

		if($eUser->empty() or $eUserOther->empty()) {
			return;
		}

		$eMailCode = $this->open($eUser);

		$this->assertTrue($this->getPending($eUserOther)->empty(), 'un autre compte ne trouve pas le code');

		$eMailCodeForged = $this->reload($eMailCode);
		$eMailCodeForged['user'] = $eUserOther;

		$fw = new \FailWatch();

		$this->assertFalse(MailCodeLib::verify($eMailCodeForged, $eMailCode['clearCode']), 'ni ne le saisit sous son nom');
		$this->assertTrue($fw->has('MailCode::expired'));
		$this->assertEquals(0, $this->reload($eMailCode)['failures'], 'sans compter d\'essai sur la ligne');

		\session\SessionLib::clean();

		$this->assertTrue($this->getPending($eUser)->empty(), 'une autre session n\'attend pas le code');

	}

	/**
	 * Un code de suppression du compte n'ouvre pas un téléchargement : l'usage borne la lecture, la saisie et la clé
	 * de session.
	 */
	public function testOtherPurposeRefused(): void {

		$eUser = $this->getUser();

		if($eUser->empty()) {
			return;
		}

		$eMailCode = $this->open($eUser, MailCode::CLOSE, NULL);

		$this->assertTrue($this->getPending($eUser)->empty(), 'le téléchargement n\'attend pas un code de suppression');
		$this->assertTrue(MailCodeLib::getPending($eUser, MailCode::CLOSE, NULL)->is($eMailCode), 'la suppression l\'attend');

		$eMailCodeForged = $this->reload($eMailCode);
		$eMailCodeForged['purpose'] = MailCode::PORTABILITY;
		$eMailCodeForged['reference'] = self::REFERENCE;

		$fw = new \FailWatch();

		$this->assertFalse(MailCodeLib::verify($eMailCodeForged, $eMailCode['clearCode']), 'un code de suppression ne se saisit pas pour un téléchargement');
		$this->assertTrue($fw->has('MailCode::expired'));
		$this->assertEquals(0, $this->reload($eMailCode)['failures'], 'sans compter d\'essai sur la ligne');
		$this->assertTrue(MailCodeLib::verify(MailCodeLib::getPending($eUser, MailCode::CLOSE, NULL), $eMailCode['clearCode']), 'et sert encore à la suppression');

	}

	public function testNewCodeClosesPrevious(): void {

		$eUser = $this->getUser();
		$eUserOther = $this->getOtherUser();

		if($eUser->empty() or $eUserOther->empty()) {
			return;
		}

		$eMailCodeFirst = $this->open($eUser);
		$eMailCodeSecond = $this->open($eUser);

		$this->assertEquals(MailCode::RESENT, $this->reload($eMailCodeFirst)['closedBy'], 'un nouveau code ferme le précédent');
		$this->assertTrue($this->getPending($eUser)->is($eMailCodeSecond), 'la session suit le nouveau');

		$eMailCodeOther = $this->open($eUserOther, MailCode::CLOSE, NULL);
		$this->open($eUser, MailCode::CLOSE, NULL);

		$this->assertEquals(NULL, $this->reload($eMailCodeOther)['closedBy'], 'un code de suppression d\'un autre compte survit à un renvoi');
		$this->assertEquals(NULL, $this->reload($eMailCodeSecond)['closedBy'], 'comme un code d\'un autre usage');

	}

	public function testCloseOpenWithoutReferenceNeedsAccount(): void {

		$thrown = FALSE;

		try {
			MailCodeLib::closeOpen(MailCode::CLOSE, NULL, MailCode::REQUESTED);
		} catch(\Exception) {
			$thrown = TRUE;
		}

		$this->assertTrue($thrown, 'sans référence ni compte, la fermeture refuse de toucher le parc');

	}

	/**
	 * Le plafond se compte par compte et par usage : cinq envois pour un téléchargement n'empêchent pas un code de
	 * suppression de partir.
	 */
	public function testMailThrottled(): void {

		$eUser = $this->getUser();

		if($eUser->empty()) {
			return;
		}

		// Le compte du décor sert aussi aux recettes dans Chrome : leurs codes de l'heure compteraient au plafond
		MailCode::model()
			->whereUser($eUser)
			->delete();

		for($i = 0; $i < MailCodeLib::LIMIT_MAIL; $i++) {
			$this->assertTrue($this->open($eUser, reference: self::REFERENCE + $i % 2)->notEmpty(), 'l\'envoi n° '.($i + 1).' part, d\'une référence ou de l\'autre');
		}

		$fw = new \FailWatch();

		$this->assertTrue($this->open($eUser)->empty(), 'au-delà du plafond, aucun code ne s\'ouvre ni ne part');
		$this->assertTrue($fw->has('MailCode::mailThrottled'));
		$this->assertEquals(MailCodeLib::LIMIT_MAIL, MailCode::model()->whereUser($eUser)->count());

		$this->assertTrue($this->open($eUser, MailCode::CLOSE, NULL)->notEmpty(), 'un code d\'un autre usage part encore');

	}

	public function testLockGoneOpensNothing(): void {

		$eUser = $this->getUser();

		if($eUser->empty()) {
			return;
		}

		$fw = new \FailWatch();

		$eMailCode = MailCodeLib::open($eUser, MailCode::PORTABILITY, self::REFERENCE, fn(): bool => FALSE, fn(string $code): array => $this->getMail($code));

		$this->assertTrue($eMailCode->empty(), 'la ligne de l\'usage partie, aucun code ne s\'ouvre');
		$this->assertFalse($fw->ko(), 'sans échec à montrer');
		$this->assertEquals(0, MailCode::model()->whereUser($eUser)->whereReference(self::REFERENCE)->count());

	}

	public function testDeleteByReferenceAndClean(): void {

		$eUser = $this->getUser();

		if($eUser->empty()) {
			return;
		}

		$eMailCode = $this->open($eUser);
		$eMailCodeOther = $this->open($eUser, reference: self::REFERENCE + 1);
		$eMailCodeClose = $this->open($eUser, MailCode::CLOSE, NULL);

		MailCodeLib::deleteByReference(MailCode::PORTABILITY, self::REFERENCE);

		$this->assertEquals(0, MailCode::model()->whereId($eMailCode)->count(), 'les codes de la référence partent');
		$this->assertEquals(1, MailCode::model()->whereId($eMailCodeOther)->count(), 'pas ceux d\'une autre');

		MailCode::model()
			->whereId($eMailCodeOther)
			->update(['createdAt' => new \Sql('NOW() - INTERVAL '.(ChallengeLib::KEEP_DAYS + 1).' DAY')]);

		MailCodeLib::clean();

		$this->assertEquals(0, MailCode::model()->whereId($eMailCodeOther)->count(), 'un code de plus de quatre-vingt-dix jours part');
		$this->assertEquals(1, MailCode::model()->whereId($eMailCodeClose)->count(), 'un code récent reste');

	}

	private function open(User $eUser, string $purpose = MailCode::PORTABILITY, ?int $reference = self::REFERENCE): MailCode {
		return MailCodeLib::open($eUser, $purpose, $reference, NULL, fn(string $code): array => $this->getMail($code));
	}

	private function getPending(User $eUser): MailCode {
		return MailCodeLib::getPending($eUser, MailCode::PORTABILITY, self::REFERENCE);
	}

	private function getMail(string $code): array {
		return ['Code', $code, '<p>'.$code.'</p>'];
	}

	private function getWrong(MailCode $e): string {
		return ($e['clearCode'] === '000000') ? '000001' : '000000';
	}

	private function reload(MailCode $e): MailCode {

		return MailCode::model()
			->select(MailCode::getSelection())
			->whereId($e)
			->get();

	}

	private function getUser(): User {

		$eUser = UserLib::getByEmail(\structure\FixtureLib::AUTHOR);

		if($this->assertDecorPresent($eUser->notEmpty(), 'la propriétaire de F1 du décor') === FALSE) {
			return new User();
		}

		return $eUser;

	}

	private function getOtherUser(): User {

		$eUser = UserLib::getByEmail('decor.f1.planning@example.org');

		if($this->assertDecorPresent($eUser->notEmpty(), 'le membre de F1 du décor') === FALSE) {
			return new User();
		}

		return $eUser;

	}

}
?>
