<?php
namespace shop;

/**
 * La référence qui ouvre une commande de boutique depuis un courriel.
 *
 * Elle était l'identifiant de la commande chiffré (`CryptLib::encrypt()`, un AES-CBC sans
 * authentification) : un client qui reconnaît le clair de sa propre référence réécrit celle de
 * n'importe quelle autre commande de la même livraison, et ouvre le panier d'un autre, avec son nom et
 * ce qu'il a commandé. La démonstration de la réécriture est dans `main\CryptSignatureTest`.
 *
 * Elle est signée depuis le 2026-09-22, et préfixée, le secret `user` servant aussi au lien de
 * vérification d'adresse. Depuis le 2026-12-06, une référence chiffrée reçoit le refus d'une référence
 * inconnue, celle d'un courriel déjà envoyé comme celle qu'on forge : le repli qui l'acceptait laissait
 * encore ouvrir la commande d'un autre client.
 *
 * Décor : la structure 7 de `CatalogFixtureTest`, une boutique, une livraison à venir et deux
 * commandes, celle du client et celle d'un autre. Tout est posé dans la transaction de la méthode.
 *
 * Lancement : dev/test package=shop file=SaleReference
 */
class SaleReferenceTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new DateModel();
	}

	private function createDate(Shop $eShop, int $days): Date {

		$cOffer = new \Collection();

		$cOffer[] = new \catalog\Offer([
			'catalog' => new \catalog\Catalog(),
			'product' => $this->getProduct(),
			'price' => 3.0,
			'priceInitial' => NULL
		]);

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', strtotime(($days - 4).' day')),
			'orderEndAt' => date('Y-m-d H:i:s', strtotime(($days - 1).' day')),
			'deliveryDate' => date('Y-m-d', strtotime($days.' day')),
			'points' => [],
			'catalogs' => NULL,
			'source' => 'date-direct',
			'cOffer' => $cOffer
		]);

		DateLib::create($eDate);

		return $eDate;

	}

	private function createShopSale(Shop $eShop, Date $eDate): \selling\Sale {

		return parent::createSale(new \selling\Customer(), [
			'shop' => $eShop,
			'shopDate' => $eDate,
			'shopShared' => FALSE,
			'preparationStatus' => \selling\Sale::CONFIRMED,
			'deliveredAt' => $eDate['deliveryDate']
		]);

	}

	private function read(string $reference): \selling\Sale {

		[$eSaleReference, ] = SaleLib::getWriteSaleForDate($this->getFixtureShop(), $this->getFixtureDate(), $reference);

		return $eSaleReference;

	}

	private function assertRefused(string $reference, string $message): void {

		$refused = FALSE;

		try {
			SaleLib::getWriteSaleForDate($this->getFixtureShop(), $this->getFixtureDate(), $reference);
		} catch(\NotExpectedAction $e) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, $message);

	}

	private Shop $eShopFixture;
	private Date $eDateFixture;

	private function getFixtureShop(): Shop {
		return $this->eShopFixture;
	}

	private function getFixtureDate(): Date {
		return $this->eDateFixture;
	}

	private function createFixture(): \selling\Sale {

		$this->eShopFixture = $this->createShop('Boutique de référence '.uniqid());
		$this->eDateFixture = $this->createDate($this->eShopFixture, 3);

		return $this->createShopSale($this->eShopFixture, $this->eDateFixture);

	}

	public function testSignedReferenceIsRead(): void {

		$eSale = $this->createFixture();

		$this->assertEquals($eSale['id'], $this->read(SaleLib::getReference($eSale))['id'], 'la commande s\'ouvre par sa référence signée');

	}

	public function testRewrittenReferenceIsRefused(): void {

		$eSale = $this->createFixture();
		$eSaleOther = $this->createShopSale($this->getFixtureShop(), $this->getFixtureDate());

		$reference = SaleLib::getReference($eSale);

		$this->assertRefused(str_replace('shopSale:'.$eSale['id'].':', 'shopSale:'.$eSaleOther['id'].':', $reference), 'une commande réécrite sous la signature d\'origine est refusée');

		$last = substr($reference, -1);
		$this->assertRefused(substr($reference, 0, -1).($last === '0' ? '1' : '0'), 'une signature altérée d\'un caractère est refusée');

		$this->assertRefused('nimportequoi', 'une référence qui n\'est ni signée ni chiffrée est refusée');

	}

	/** Le secret `user` sert aussi au lien de vérification d'adresse : seul le préfixe les sépare. */
	public function testEmailHashIsNotAReference(): void {

		$this->createFixture();

		$this->assertRefused(\user\EmailLib::computeHash($this->getUser()), 'un lien de vérification d\'adresse, signé sous le même secret, ne vaut pas comme référence de commande');

	}

	/** Une référence chiffrée des courriels envoyés avant la signature reçoit le refus d'une référence inconnue. */
	public function testLegacyEncryptedReferenceIsRefused(): void {

		$eSale = $this->createFixture();

		$this->assertRefused('nimportequoi', 'une référence inconnue est refusée');
		$this->assertRefused(\main\CryptLib::encrypt($eSale['id'], 'user'), 'une référence chiffrée, comme celles des courriels déjà envoyés, reçoit le même refus');

		$this->assertEquals($eSale['id'], $this->read(SaleLib::getReference($eSale))['id'], 'la référence signée de la même commande l\'ouvre');

	}

	/**
	 * Brèche fermée (chantier 15b, lot L6h, relevée par la passe sécurité de L6g) : sur l'IV d'un jeton `user`
	 * dont il connaît le clair, une de ses anciennes références ou n'importe quel autre, un client forge la
	 * référence chiffrée de n'importe quelle commande, tant que l'identifiant tient dans un bloc. Il lisait alors
	 * la commande d'un autre client, et la modifiait dans une boutique anonyme. La référence forgée reçoit le
	 * refus d'une référence inconnue.
	 */
	public function testForgedLegacyReferenceIsRefused(): void {

		$eSale = $this->createFixture();
		$eSaleOther = $this->createShopSale($this->getFixtureShop(), $this->getFixtureDate());

		$block = fn(string $value): string => $value.str_repeat(chr(16 - strlen($value)), 16 - strlen($value));

		$forge = function(string $known, string $target) use($block): string {
			$raw = base64_decode(\main\CryptLib::encrypt($known, 'user'));
			return base64_encode((substr($raw, 0, 16) ^ $block($known) ^ $block($target)).substr($raw, 16));
		};

		$target = (string)$eSaleOther['id'];

		// Depuis sa propre référence, puis depuis un clair d'une autre longueur : le bourrage se réécrit avec
		foreach([(string)$eSale['id'], '123'] as $known) {

			$forged = $forge($known, $target);

			// Le forgeage tient : le clair visé se lit sous le secret, et seul le retrait du repli le bloque
			$this->assertEquals($target, \main\CryptLib::decrypt($forged, 'user'), 'la référence forgée depuis « '.$known.' » se déchiffre en l\'identifiant d\'une autre commande sans le secret');

			$this->assertRefused($forged, 'la référence forgée depuis « '.$known.' » reçoit le refus d\'une référence inconnue');

		}

	}

}
?>
