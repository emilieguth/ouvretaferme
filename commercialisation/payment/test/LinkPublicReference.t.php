<?php
namespace payment;

/**
 * La référence qui ramène un client sur la confirmation de son paiement en ligne.
 *
 * Elle était l'identifiant du lien chiffré (`CryptLib::encrypt()`, un AES-CBC sans authentification) :
 * le porteur d'une référence réécrivait celle de n'importe quel autre lien et lisait la confirmation
 * d'un autre client, son montant et ce qu'il a payé. La démonstration de la réécriture est dans
 * `main\CryptSignatureTest`.
 *
 * Elle est signée depuis le 2026-09-22, et préfixée, le secret `payment` servant aussi au `state` du
 * retour Stripe. Une référence chiffrée reçoit le refus d'une référence inconnue, celle d'un lien créé
 * avant la signature comme celle qu'on forge : le repli qui l'acceptait laissait encore lire la
 * confirmation d'un autre client.
 *
 * Tout se joue en transaction annulée par `tearDown()`, la dev étant partagée par plusieurs sessions.
 *
 * Lancement : dev/test package=payment file=LinkPublicReference
 */
class LinkPublicReferenceTest extends \Test {

	private const STRUCTURE = \structure\FixtureLib::F1;

	/** Un lien d'avant la signature, le seul dont le repli retiré acceptait la référence chiffrée. */
	private const LEGACY_CREATED_AT = '2026-09-15 12:00:00';

	private const BLOCK = 16;

	private \structure\Structure $eStructure;

	public function init(): void {

		$this->eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		if($this->eStructure->empty()) {
			throw new \Exception('Structure de référence #'.self::STRUCTURE.' introuvable : sème le décor par structure/configure/fixtureAi write=1, ou importe la copie de production pour une structure réelle');
		}

	}

	public function setUp(): void {
		Link::model()->beginTransaction();
	}

	public function tearDown(): void {
		Link::model()->rollBack();
	}

	private function createLink(?string $createdAt = NULL): Link {

		$eLink = new Link([
			'source' => Link::WALLET,
			'structure' => $this->eStructure,
			'amountIncludingVat' => 12.50,
			'validUntil' => date('Y-m-d', strtotime('+30 day')),
			'status' => Link::PAID,
		]);

		if($createdAt !== NULL) {
			$eLink['createdAt'] = $createdAt;
		}

		// Posé par le modèle : LinkLib::create() valide un client et crée le lien chez Stripe, ce qu'un
		// décor n'a pas à faire pour éprouver la lecture d'une référence
		Link::model()->insert($eLink);

		return $eLink;

	}

	private static function read(?string $reference): ?int {

		$eLink = LinkLib::getByPublicReference($reference);

		return $eLink->empty() ? NULL : $eLink['id'];

	}

	public function testSignedReferenceIsRead(): void {

		$eLink = $this->createLink();

		$this->assertEquals($eLink['id'], self::read(LinkLib::getPublicReference($eLink)), 'le lien s\'ouvre par sa référence signée');

	}

	public function testRewrittenReferenceIsRefused(): void {

		$eLink = $this->createLink();
		$reference = LinkLib::getPublicReference($eLink);

		$this->assertEquals(NULL, self::read(str_replace('paymentLink:'.$eLink['id'].':', 'paymentLink:'.($eLink['id'] + 1).':', $reference)), 'un identifiant réécrit sous la signature d\'origine est refusé');

		$last = substr($reference, -1);
		$this->assertEquals(NULL, self::read(substr($reference, 0, -1).($last === '0' ? '1' : '0')), 'une signature altérée d\'un caractère est refusée');

		$this->assertEquals(NULL, self::read('nimportequoi'), 'une référence qui n\'est ni signée ni chiffrée est refusée');
		$this->assertEquals(NULL, self::read(NULL), 'une adresse sans référence est refusée');

	}

	/** Le secret `payment` sert aussi au `state` du retour Stripe : seul le préfixe les sépare. */
	public function testStripeStateIsNotAReference(): void {

		$this->assertEquals(NULL, self::read(\main\CryptLib::sign('stripe:'.self::STRUCTURE.':1:'.time(), 'payment')), 'un state de retour Stripe, signé sous le même secret, ne vaut pas comme référence de lien');

	}

	/** Une référence chiffrée, comme celles figées chez Stripe pour les liens d'avant la signature, reçoit le refus d'une référence inconnue. */
	public function testLegacyEncryptedReferenceIsRefused(): void {

		$eLink = $this->createLink(self::LEGACY_CREATED_AT);

		$this->assertEquals(NULL, self::read(\main\CryptLib::encrypt($eLink['id'], 'payment')), 'une référence chiffrée ne s\'ouvre plus');
		$this->assertEquals($eLink['id'], self::read(LinkLib::getPublicReference($eLink)), 'la référence signée du même lien l\'ouvre');

	}

	/**
	 * Brèche fermée : sur l'IV d'un chiffré `payment` dont il connaît le clair, l'ancienne référence d'un
	 * lien ou l'ancien `state` OAuth Stripe, qui chiffrait le numéro de la structure, un porteur forge la
	 * référence chiffrée de n'importe quel lien dont l'identifiant tient dans un bloc, et lisait la
	 * confirmation d'un autre client. La référence forgée reçoit le refus d'une référence inconnue.
	 */
	public function testForgedLegacyReferenceIsRefused(): void {

		$eLink = $this->createLink(self::LEGACY_CREATED_AT);
		$eLinkOther = $this->createLink(self::LEGACY_CREATED_AT);

		$target = (string)$eLinkOther['id'];

		// Depuis la référence de son propre lien, puis depuis un clair d'une autre longueur, comme un numéro de structure
		foreach([(string)$eLink['id'], (string)self::STRUCTURE] as $known) {

			$raw = base64_decode(\main\CryptLib::encrypt($known, 'payment'));
			$forged = base64_encode((substr($raw, 0, self::BLOCK) ^ self::getBlock($known) ^ self::getBlock($target)).substr($raw, self::BLOCK));

			// Le forgeage tient : le clair visé se lit sous le secret, et seul le retrait du repli le bloque
			$this->assertEquals($target, \main\CryptLib::decrypt($forged, 'payment'), 'la référence forgée depuis « '.$known.' » se déchiffre en l\'identifiant d\'un autre lien sans le secret');
			$this->assertEquals(NULL, self::read($forged), 'la référence forgée depuis « '.$known.' » reçoit le refus d\'une référence inconnue');

		}

	}

	/** Le clair d'un bloc unique, complété comme PKCS#7 le fait. */
	private static function getBlock(string $data): string {

		$padding = self::BLOCK - strlen($data);

		return $data.str_repeat(chr($padding), $padding);

	}

}
?>
