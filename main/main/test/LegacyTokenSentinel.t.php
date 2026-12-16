<?php
namespace main;

/**
 * Les replis qui acceptent encore un jeton chiffré, et la date à laquelle ils s'enlèvent.
 *
 * `CryptLib::encrypt()` est un AES-CBC sans authentification : l'IV voyage en clair devant le chiffré,
 * donc qui connaît le clair d'un jeton réécrit celui de n'importe quel autre, sans connaître le secret.
 * Les jetons publics du produit sont passés à `CryptLib::sign()` le 2026-09-22, mais ceux déjà émis
 * vivaient dans les boîtes de réception des clients et dans les adresses de retour figées chez Stripe :
 * chaque lecture acceptait donc les deux formes, le temps que les anciens jetons s'éteignent. Seule reste,
 * dans `basket.js`, la reprise de l'ancien nom de clé d'un panier du stockage local, qui ne lit aucun jeton chiffré.
 *
 * Le lien de vérification d'adresse a quitté cette liste le 2026-12-06, avant l'échéance : son repli laissait
 * forger un lien qui vérifiait une adresse sans la détenir (`user\EmailHashTest::testForgedLegacyHashIsRefused()`).
 * La référence de commande des boutiques l'a suivi le même jour : son repli laissait forger la référence d'une
 * autre commande, la lire, et la modifier dans une boutique anonyme (`shop\SaleReferenceTest::testForgedLegacyReferenceIsRefused()`).
 * La référence de lien de paiement est partie à son tour, avant l'échéance : son repli laissait forger la référence
 * d'un autre lien et lire la confirmation d'un autre client (`payment\LinkPublicReferenceTest::testForgedLegacyReferenceIsRefused()`).
 *
 * Un repli de ce genre ne s'enlève jamais tout seul. Une consigne écrite dans un fichier de notes n'est
 * lue par personne, et le commentaire posé sur le repli n'est lu que par qui ouvre déjà ce fichier. Ce
 * test échoue le jour de l'échéance, devant tout le monde, en nommant fichier par fichier ce qu'il faut
 * retirer. Jusque-là il vérifie que chaque repli déclaré est bien encore là et qu'aucun autre ne s'est
 * ajouté sans rejoindre cette liste.
 *
 * Repousser l'échéance, c'est changer `DEADLINE` **et** la date écrite dans chacun des commentaires
 * déclarés, que le premier contrôle compare.
 *
 * Lancement : dev/test package=main file=LegacyTokenSentinel
 */
class LegacyTokenSentinelTest extends \Test {

	const DEADLINE = '2026-12-31';

	const MARKER = 'TRANSITION jusqu\'au '.self::DEADLINE;

	/**
	 * Un repli par jeton public, avec le geste exact qui l'enlève.
	 */
	const FALLBACKS = [

		'commercialisation/shop/static/js/basket.js' => 'BasketManage.getBasket() : retirer la reprise de la clé `cryptedReference`. Un panier déposé dans le stockage local avant le renommage y vit quinze jours ; passé ce délai, il n\'en reste aucun.',

	];

	public function testDeclaredFallbacksArePresent(): void {

		$missing = [];

		foreach(self::FALLBACKS as $file => $todo) {

			$path = \dev\SentinelLib::getRoot().'/'.$file;

			if(is_file($path) === FALSE or str_contains(file_get_contents($path), self::MARKER) === FALSE) {
				$missing[] = $file;
			}

		}

		$this->assertEquals([], $missing, 'repli déclaré que son fichier ne porte plus, ou dont la date ne suit plus DEADLINE, retirer la déclaration ou aligner le commentaire : '.implode(' · ', $missing));

	}

	public function testNoUndeclaredFallback(): void {

		$found = [];

		// Le javascript compte aussi : la clé que le PHP pose dans le stockage local, c'est lui qui
		// la relit, et son repli se périme au même endroit que les autres
		$files = \dev\SentinelLib::getFiles('.php') + \dev\SentinelLib::getFiles('.js');

		foreach($files as $file => $path) {

			if(fnmatch('*Sentinel*.t.php', basename($file))) {
				continue;
			}

			if(str_contains(file_get_contents($path), 'TRANSITION jusqu\'au ') and isset(self::FALLBACKS[$file]) === FALSE) {
				$found[] = $file;
			}

		}

		$this->assertEquals([], $found, 'repli de transition qu\'aucune déclaration ne porte, ajouter son geste de retrait à FALLBACKS : '.implode(' · ', $found));

	}

	public function testDeadlineIsNotReached(): void {

		$todo = [];

		foreach(self::FALLBACKS as $file => $geste) {
			$todo[] = $file.' ('.$geste.')';
		}

		$this->assertTrue(date('Y-m-d') <= self::DEADLINE, 'échéance du '.self::DEADLINE.' atteinte, les jetons chiffrés ne sont plus acceptés nulle part : '.implode(' · ', $todo));

	}

}
?>
