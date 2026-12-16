<?php
namespace design;

/**
 * L'onglet Tests du design system décrit-il toutes les structures du décor, et seulement elles ?
 *
 * Le contrat que personne ne peut rappeler à celui qui l'enfreindra : une structure s'ajoute au décor
 * dans `base/structure/lib/Fixture.l.php`, loin de cette page, par une session qui écrit un test et
 * n'a aucune raison d'ouvrir le design system. Ce qui se déduit du décor (nom, type, comptes) se lit
 * dans `DECOR` par `DecorLib` et ne peut pas diverger ; ce qui ne s'en déduit pas (à quoi sert la
 * structure, sa famille sur la page, le libellé de chaque rôle) est écrit dans `DecorUi`, et c'est
 * ce que le test tient face à `DECOR`, dans les deux sens.
 *
 * `DECOR` fait foi : un écart se corrige toujours dans `DecorUi`, jamais dans le décor, qui ne
 * change que pour les tests et avec son fichier de migration.
 *
 * Aucune écriture en base : tout se lit dans les constantes et le rendu de la page.
 *
 * Lancement : dev/test package=design file=DecorSentinel
 */
class DecorSentinelTest extends \Test {

	public function testEveryStructureHasItsSheet(): void {

		$codes = array_keys(DecorLib::getStructures());
		$sheets = array_keys(new DecorUi()->getTexts());

		$missing = array_values(array_diff($codes, $sheets));
		$this->assertEquals([], $missing, 'structure du décor sans fiche, à écrire dans DecorUi::getTexts() (DECOR fait foi) : '.implode(', ', $missing));

		$orphans = array_values(array_diff($sheets, $codes));
		$this->assertEquals([], $orphans, 'fiche sans structure dans DECOR, à retirer de DecorUi::getTexts() (DECOR fait foi) : '.implode(', ', $orphans));

	}

	/**
	 * Chaque fiche porte ses quatre listes, et aucune n'est vide : une ligne sans puce s'afficherait
	 * sous son titre sans rien dire.
	 */
	public function testEverySheetIsComplete(): void {

		$incomplete = [];

		foreach(new DecorUi()->getTexts() as $code => $text) {

			$keys = array_keys($text);
			sort($keys);

			if($keys !== ['pas', 'porte', 'quand', 'usage'] or in_array([], $text, TRUE)) {
				$incomplete[] = $code;
			}

		}

		$this->assertEquals([], $incomplete, 'fiche de DecorUi::getTexts() sans ses quatre listes usage, porte, pas et quand, ou avec une liste vide : '.implode(', ', $incomplete));

	}

	public function testEveryStructureIsInOneFamily(): void {

		$codes = array_keys(DecorLib::getStructures());

		$placed = [];

		foreach(new DecorUi()->getFamilies() as $family) {
			foreach($family['codes'] as $code) {
				$placed[] = $code;
			}
		}

		$missing = array_values(array_diff($codes, $placed));
		$this->assertEquals([], $missing, 'structure du décor dans aucune famille, à ranger dans DecorUi::getFamilies() (DECOR fait foi) : '.implode(', ', $missing));

		$orphans = array_values(array_unique(array_diff($placed, $codes)));
		$this->assertEquals([], $orphans, 'code de DecorUi::getFamilies() sans structure dans DECOR, à retirer (DECOR fait foi) : '.implode(', ', $orphans));

		$twice = array_values(array_unique(array_diff_assoc($placed, array_unique($placed))));
		$this->assertEquals([], $twice, 'structure rangée dans plusieurs familles de DecorUi::getFamilies(), à n\'en garder qu\'une : '.implode(', ', $twice));

	}

	/**
	 * Les clés de rôle se lisent sur les comptes que `DecorLib` rend, fantômes compris : c'est ce
	 * que la page affiche, et un fantôme y porte la clé `ghost` que `DECOR` n'écrit pas.
	 */
	public function testEveryRoleHasItsLabel(): void {

		$used = [];

		foreach(DecorLib::getStructures() as $structure) {
			foreach($structure['members'] as $member) {
				$used[] = $member['role'];
			}
		}

		$used = array_values(array_unique($used));
		$labels = array_keys(new DecorUi()->getRoles());

		$missing = array_values(array_diff($used, $labels));
		$this->assertEquals([], $missing, 'rôle sans libellé, à ajouter à DecorUi::getRoles() (DECOR fait foi) : '.implode(', ', $missing));

		$orphans = array_values(array_diff($labels, $used));
		$this->assertEquals([], $orphans, 'libellé de DecorUi::getRoles() pour un rôle que DECOR n\'emploie plus, à retirer (DECOR fait foi) : '.implode(', ', $orphans));

	}

	public function testEveryKindHasItsIcon(): void {

		$used = array_values(array_unique(array_column(DecorLib::getStructures(), 'kind')));
		$icons = array_keys(new DecorUi()->getIcons());

		$missing = array_values(array_diff($used, $icons));
		$this->assertEquals([], $missing, 'type de structure sans icône, à ajouter dans DecorUi::getIcons() (DECOR fait foi) : '.implode(', ', $missing));

		$orphans = array_values(array_diff($icons, $used));
		$this->assertEquals([], $orphans, 'icône de DecorUi::getIcons() pour un type que DECOR n\'emploie plus, à retirer (DECOR fait foi) : '.implode(', ', $orphans));

	}

	public function testThePageRenders(): void {

		$structures = DecorLib::getStructures();
		$users = DecorLib::getUsers();

		foreach([FALSE, TRUE] as $forAgents) {

			$this->assertTrue(new DecorUi()->all($structures, $users, $forAgents) !== '', 'l\'onglet Tests ne rend rien');

		}

	}

}
?>
