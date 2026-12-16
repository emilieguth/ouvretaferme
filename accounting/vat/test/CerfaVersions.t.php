<?php
namespace vat;

/**
 * Veille sur les millésimes de formulaire.
 *
 * La DGFiP republie ses CERFA chaque année, parfois avec des lignes en plus, en moins, ou des taux
 * changés. Rien ne nous prévient : c'est ce test qui le fait, en devenant rouge quand le registre
 * n'a pas suivi le calendrier.
 *
 * Il échoue donc volontairement au fil du temps, sans qu'aucun code n'ait changé. Ce n'est pas une
 * régression : c'est le rappel annuel, doublé d'une alerte sur le Discord de l'équipe (cf. le cron
 * de veille des formulaires). Les deux s'appuient sur CerfaLib::getMissingVersions(), qui porte le
 * calendrier de publication de la DGFiP.
 *
 * Lancement : dev/test package=vat file=CerfaVersions
 */
class CerfaVersionsTest extends \Test {

	public function testRegistryFollowsTheCalendar(): void {

		$missing = CerfaLib::getMissingVersions();

		$this->assertEquals(
			[],
			$missing,
			"Millésime manquant : ".json_encode($missing).".\n"
			."Vérifier sur impots.gouv.fr (rubrique Recherche de formulaires) si un nouveau millésime est paru :\n"
			."  - CA3 : formulaire 3310-CA3-SD, son annexe 3310-A-SD et la notice 3310-NOT-CA3-SD ;\n"
			."  - CA12 : formulaire 3517-S-SD et notice 3517-S-NOT-SD ;\n"
			."  - CA12A : formulaire 3517-AGR-SD et notice 3517-AGR-NOT-SD.\n"
			."Comparer le nouveau formulaire au précédent, puis créer une classe de millésime qui étend "
			."la précédente en ne surchargeant que ce qui change, sa classe de rendu, et l'inscrire dans "
			."VatSetting::CERFA_VERSIONS."
		);

	}

	/**
	 * Chaque millésime porte son propre tarif pour la case 4296.
	 *
	 * La loi le fixe sans l'indexer (CGI, art. 1613 quater, II 1°), mais un tarif partagé par tous
	 * les millésimes ferait recalculer une déclaration passée le jour où la loi le change. On exige
	 * que la classe déclarante soit celle du millésime : un millésime hérite de son prédécesseur, il
	 * reprendrait donc son tarif sans que rien ne le dise.
	 */
	public function testBeveragePriceIsDeclaredPerVersion(): void {

		foreach(VatSetting::CERFA_VERSIONS as $type => $versions) {

			foreach($versions as $year => $class) {

				$declaring = new \ReflectionClassConstant($class, 'NON_ALCOHOLIC_BEVERAGE_PRICE')->getDeclaringClass()->getName();

				$this->assertEquals(
					$class,
					$declaring,
					$type.' '.$year." : le tarif de la case 4296 doit être déclaré par le millésime lui-même, ici il vient de ".$declaring
				);

			}

		}

	}

	/**
	 * Le calendrier de publication n'est pas le même selon le formulaire, et rien ne se dit avant
	 * mars : c'est ce qui évite une alerte inutile en janvier, quand la DGFiP n'a encore rien publié.
	 */
	public function testCalendarPerForm(): void {

		$this->assertEquals([], CerfaLib::getMissingVersions(2027, 1), 'janvier : on laisse le temps de publier');
		$this->assertEquals([], CerfaLib::getMissingVersions(2026, 6), 'registre à jour en 2026');

		$this->assertEquals(
			[Declaration::CA12 => 2026],
			CerfaLib::getMissingVersions(2027, 3),
			'mars 2027 : la CA3 2027 et la CA12A 2026 sont au registre, la CA12 attend celui de l\'exercice précédent'
		);

		$this->assertEquals(
			[Declaration::CA3 => 2028, Declaration::CA12 => 2026, Declaration::CA12A => 2027],
			CerfaLib::getMissingVersions(2028, 3),
			'mars 2028 : la CA12 n\'attend jamais un millésime au-delà de 2026, sa série s\'arrête avec le régime simplifié'
		);

	}

	/**
	 * L'alerte Discord ne s'exécutera vraiment que le jour où un millésime manquera : ce qu'elle
	 * utilise doit donc être vérifié maintenant, pas dans un an.
	 */
	public function testAlertHasWhatItNeeds(): void {

		$labels = DeclarationUi::p('cerfa')->values;

		foreach(array_keys(VatSetting::CERFA_VERSIONS) as $type) {
			$this->assertEquals(TRUE, isset($labels[$type]), $type.' - libellé du formulaire pour l\'alerte');
		}

		$this->assertEquals(
			TRUE,
			method_exists(\communication\TeamChannelLib::class, 'send'),
			'canal d\'alerte de l\'équipe'
		);

	}

	/**
	 * Chaque millésime inscrit au registre doit exister, se déclarer du bon type et de la bonne
	 * année, et disposer de sa classe de rendu — une entrée mal recopiée ne se verrait qu'à l'écran.
	 */
	public function testRegistryIsConsistent(): void {

		foreach(VatSetting::CERFA_VERSIONS as $type => $versions) {

			foreach($versions as $year => $class) {

				$this->assertEquals(TRUE, class_exists($class), $class.' - classe de calcul');
				$this->assertEquals($type, $class::getType(), $class.' - type déclaré');
				$this->assertEquals($year, $class::getYear(), $class.' - millésime déclaré');

				$this->assertEquals(
					TRUE,
					class_exists(str_replace('Lib', 'Ui', $class)),
					$class.' - classe de rendu (cf. VatUi::getCerfa())'
				);

			}

		}

	}

	/**
	 * Un millésime absent du registre est signalé à l'écran, de quelque côté qu'il manque.
	 *
	 * resolve() sert alors le formulaire connu le plus proche, ce qui vaut mieux que de laisser
	 * l'utilisateur sans rien à l'échéance — mais il remplit un imprimé qui n'est pas celui de son
	 * année. Vers l'avant, le cron prévient l'équipe et le drapeau prévient celui qui déclare ;
	 * vers l'arrière, le drapeau est le seul signal, le cron ne regardant que la campagne en cours.
	 */
	public function testMissingVersionIsFlagged(): void {

		foreach(VatSetting::CERFA_VERSIONS as $type => $versions) {

			$last = max(array_keys($versions));
			$first = min(array_keys($versions));

			$this->assertEquals(NULL, CerfaLib::getVersionGap($type, $last), $type.' : le dernier millésime connu ne manque pas');
			$this->assertEquals(NULL, CerfaLib::getVersionGap($type, $first), $type.' : le plus ancien non plus');
			$this->assertFalse(CerfaLib::isVersionMissing($type, $last), $type.' : le dernier millésime connu ne manque pas');

			$this->assertEquals(CerfaLib::VERSION_AHEAD, CerfaLib::getVersionGap($type, $last + 1), $type.' : l\'année suivante manque, vers l\'avant');
			$this->assertTrue(CerfaLib::isVersionMissing($type, $last + 1), $type.' : l\'année suivante manque');

			$this->assertEquals(CerfaLib::VERSION_BEHIND, CerfaLib::getVersionGap($type, $first - 1), $type.' : l\'année précédant le plus ancien manque, vers l\'arrière');
			$this->assertTrue(CerfaLib::isVersionMissing($type, $first - 1), $type.' : l\'année précédant le plus ancien manque');

		}

		// Cas qui a motivé le signalement vers l'arrière : le registre du 3517-AGR démarre en 2025,
		// un exercice 2024 est donc servi sur le millésime 2025 et doit le dire
		$this->assertEquals(CerfaLib::VERSION_BEHIND, CerfaLib::getVersionGap(Declaration::CA12A, 2024), 'un exercice CA12A 2024 est signalé');
		$this->assertEquals(NULL, CerfaLib::getVersionGap(Declaration::CA12, 2024), 'un exercice CA12 2024 a bien son millésime');

		$this->assertEquals(NULL, CerfaLib::getVersionGap('inconnu', 2030), 'un type de formulaire inconnu ne déclenche rien');
		$this->assertFalse(CerfaLib::isVersionMissing('inconnu', 2030), 'un type de formulaire inconnu ne déclenche rien');

	}

}
?>
