<?php
namespace payment;

/**
 * Chaque Lib du package se charge.
 *
 * Une signature incompatible avec la classe parente est une erreur fatale au chargement, même sur une
 * méthode statique, et aucun test fonctionnel ne la voit tant qu'il ne touche pas la classe. Cas vu le
 * 2026-09-14 : `StripeLib` devenu Lib du module `Stripe` (et donc héritier de `StripeCrud::create(Stripe)`),
 * `StripeLinkLib extends StripeLib` et son `create(Stripe, Link): array` faisaient tomber la création de
 * lien de paiement et le webhook Stripe, tous les tests du package restant verts.
 *
 * Lancement : dev/test package=payment file=LibLoad
 */
class LibLoadTest extends \Test {

	public function testEveryLibLoads(): void {

		$files = glob(dirname(__DIR__).'/lib/*.l.php');

		$this->assertTrue(count($files) > 0, 'les Lib du package sont trouvées');

		foreach($files as $file) {

			$class = '\\payment\\'.basename($file, '.l.php').'Lib';

			$this->assertTrue(class_exists($class), $class.' se charge');

		}

	}

}
?>
