<?php
namespace user;

/**
 * Le lien qui vérifie une adresse électronique.
 *
 * Il était `<utilisateur>/<adresse>` chiffré (`CryptLib::encrypt()`, un AES-CBC sans authentification)
 * dont le premier bloc se réécrit en posant la différence des clairs sur l'IV, sans connaître le
 * secret. La démonstration de la réécriture est dans `main\CryptSignatureTest`.
 *
 * Il est signé depuis le 2026-09-22. L'adresse n'y entre plus en clair mais par un condensé
 * (`CryptLib::digest()`), un lien de vérification voyageant dans une chaîne de requête : ce que le
 * chiffrement cachait, la signature le montrerait. Le contrôle, lui, ne change pas, une adresse
 * modifiée depuis l'envoi invalide le lien. Depuis le 2026-12-06, un lien chiffré reçoit le refus d'un
 * lien invalide, celui des boîtes de réception comme celui qu'on forge : le repli qui l'acceptait laissait
 * un compte vérifier une adresse posée sur lui sans la détenir.
 *
 * Tout se joue en transaction annulée par `tearDown()`, la dev étant partagée par plusieurs sessions.
 *
 * Lancement : dev/test package=user file=EmailHash
 */
class EmailHashTest extends \Test {

	public function setUp(): void {
		User::model()->beginTransaction();
	}

	public function tearDown(): void {
		User::model()->rollBack();
	}

	/**
	 * Posé par le modèle : UserLib::create() ouvre une inscription complète, quand ces cas n'ont besoin
	 * que d'un compte non vérifié portant une adresse.
	 */
	private function createUser(): User {

		$eUser = new User([
			'lastName' => 'Vérification',
			'email' => 'verification-'.uniqid().'@example.org',
			'verified' => FALSE,
		]);

		User::model()->insert($eUser);

		return $eUser;

	}

	private function isVerified(User $eUser): bool {

		return UserLib::getById($eUser['id'], ['id', 'verified'])['verified'];

	}

	private function validate(string $hash): bool {

		$fw = new \FailWatch();

		EmailLib::validate($hash);

		return $fw->ok();

	}

	/**
	 * Le refus que l'accueil affiche pour ce lien, NULL s'il est accepté.
	 */
	private function refusal(string $hash): ?string {

		$fw = new \FailWatch();

		EmailLib::validate($hash);

		return $fw->getLast();

	}

	public function testSignedHashVerifies(): void {

		$eUser = $this->createUser();

		$this->assertTrue($this->validate(EmailLib::computeHash($eUser)), 'le lien signé est accepté');
		$this->assertTrue($this->isVerified($eUser), 'et l\'adresse est vérifiée');

	}

	public function testRewrittenHashIsRefused(): void {

		$eUser = $this->createUser();
		$eUserOther = $this->createUser();

		$hash = EmailLib::computeHash($eUser);

		$this->assertFalse($this->validate(str_replace('userEmail:'.$eUser['id'].':', 'userEmail:'.$eUserOther['id'].':', $hash)), 'un compte réécrit sous la signature d\'origine est refusé');

		$last = substr($hash, -1);
		$this->assertFalse($this->validate(substr($hash, 0, -1).($last === '0' ? '1' : '0')), 'une signature altérée d\'un caractère est refusée');

		$this->assertFalse($this->validate('nimportequoi'), 'un lien qui n\'est ni signé ni chiffré est refusé');
		$this->assertFalse($this->isVerified($eUser), 'aucun de ces liens n\'a vérifié l\'adresse');

	}

	/** L'adresse ne voyage plus dans le lien, mais le contrôle qu'elle n'a pas changé reste. */
	public function testHashOfAnotherAddressIsRefused(): void {

		$eUser = $this->createUser();

		$hash = EmailLib::computeHash($eUser);

		$eUser['email'] = 'verification-'.uniqid().'@example.org';
		User::model()->select('email')->update($eUser);

		$this->assertFalse($this->validate($hash), 'un lien émis pour l\'adresse précédente est refusé');
		$this->assertFalse($this->isVerified($eUser), 'et l\'adresse nouvelle n\'est pas vérifiée pour autant');

	}

	/** Le secret `user` sert aussi à la référence d'une commande de boutique : seul le préfixe les sépare. */
	public function testShopReferenceIsNotAHash(): void {

		$eUser = $this->createUser();

		$this->assertFalse($this->validate(\main\CryptLib::sign('shopSale:'.$eUser['id'], 'user')), 'une référence de commande, signée sous le même secret, ne vaut pas comme lien de vérification');

	}

	/** Un lien chiffré des boîtes de réception, envoyé avant la signature, reçoit le refus d'un lien invalide. */
	public function testLegacyEncryptedHashIsRefused(): void {

		$eUser = $this->createUser();

		$this->assertEquals($this->refusal('nimportequoi'), $this->refusal(\main\CryptLib::encrypt($eUser['id'].'/'.$eUser['email'], 'user')), 'un lien chiffré reçoit le refus d\'un lien invalide');
		$this->assertEquals('user\\User::invalidHash', $this->refusal(\main\CryptLib::encrypt($eUser['id'].'/'.$eUser['email'], 'user')), 'et ce refus est celui du code invalide, que l\'accueil affiche');
		$this->assertFalse($this->isVerified($eUser), 'l\'adresse n\'est pas vérifiée');

		$this->assertTrue($this->validate(EmailLib::computeHash($eUser)), 'le lien redemandé, signé, est accepté');
		$this->assertTrue($this->isVerified($eUser), 'et vérifie l\'adresse');

	}

	/**
	 * Brèche fermée (chantier 15b, lot L6g, consignée par L6d) : un compte pose une adresse qu'il ne détient pas
	 * sur lui, puis forge `<son id>/<adresse>` sur l'IV d'un jeton `user` dont il connaît le clair, comme la
	 * référence d'une de ses anciennes commandes, tant que le clair forgé tient dans un bloc. Le lien forgé reçoit
	 * le refus d'un lien invalide, et l'adresse reste non vérifiée.
	 */
	public function testForgedLegacyHashIsRefused(): void {

		$eUser = $this->createUser();

		// Une adresse courte que personne ne porte, pour que `<id>/<adresse>` tienne dans un bloc
		$email = substr(uniqid(), -3).'@x.io';

		if($this->assertDecorPresent(User::model()->whereEmail($email)->exists() === FALSE and strlen($eUser['id'].'/'.$email) < 16, 'une adresse '.$email.' que personne ne porte, et un clair forgé qui tient dans un bloc') === FALSE) {
			return;
		}

		// Sans build() : il jugerait la forme de l'adresse, que le cas fixe courte et valide pour tenir dans un bloc
		$eUser['email'] = $email;
		User::model()->select('email')->update($eUser);

		$block = fn(string $data) => $data.str_repeat(chr(16 - strlen($data)), 16 - strlen($data));

		$raw = base64_decode(\main\CryptLib::encrypt('123', 'user'));
		$forged = base64_encode((substr($raw, 0, 16) ^ $block('123') ^ $block($eUser['id'].'/'.$email)).substr($raw, 16));

		// Le forgeage tient : le clair qu'il vise se lit sous le secret, et seul le refus du repli le bloque
		$this->assertEquals($eUser['id'].'/'.$email, \main\CryptLib::decrypt($forged, 'user'), 'le lien forgé se déchiffre en `<id>/<adresse>` sans le secret');

		$this->assertEquals('user\\User::invalidHash', $this->refusal($forged), 'un lien forgé sans le secret reçoit le refus d\'un lien invalide');
		$this->assertFalse($this->isVerified($eUser), 'et ne vérifie pas l\'adresse que le compte ne détient pas');

	}

}
?>
