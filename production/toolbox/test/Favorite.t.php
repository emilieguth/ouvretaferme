<?php
namespace toolbox;

/**
 * Les outils qu'une personne épingle à son menu : personnels, trois au plus, dans l'ordre où elle les
 * a épinglés, sur sa ligne de membre (`structure\Member.viewToolboxFavorites`), et ce que le menu en
 * lit.
 *
 * Le décor est celui des tests (`FixtureLib`) : l'administratrice et le membre au planning de F1,
 * l'administrateur de F2. Chaque cas pose lui-même la liste dont il part.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). La ligne du membre connecté est
 * gardée en mémoire par `MemberLib::getOnline()`, que chaque cas vide avant et après lui.
 *
 * Lancement : dev/test package=toolbox file=Favorite
 */
class FavoriteTest extends \Test {

	const ADMIN = 'decor.f1.admin@example.org';
	const PLANNING = 'decor.f1.planning@example.org';
	const ADMIN_OTHER = 'decor.f2.admin@example.org';

	private \user\User $eUserInitial;

	public function setUp(): void {

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		\structure\MemberLib::clearCache();
		\structure\Member::model()->beginTransaction();

	}

	public function tearDown(): void {

		\structure\Member::model()->rollBack();
		\structure\MemberLib::clearCache();

		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	/**
	 * La structure du décor, entière : savoir si un outil lui est ouvert lit son type et le rôle de la
	 * personne connectée (`ToolboxSetting::isOpen()`).
	 */
	private function connect(string $email, int $structure): \structure\Structure {

		\user\ConnectionLib::setOnline(\user\UserLib::getByEmail($email));
		\structure\MemberLib::clearCache();

		return \structure\StructureLib::getById($structure);

	}

	/**
	 * La liste dont le cas part, sur la ligne de cette personne dans cette structure.
	 */
	private function pose(string $email, int $structure, ?array $tools): void {

		$eMember = \structure\MemberLib::getByUserAndStructure(\user\UserLib::getByEmail($email, ['id']), new \structure\Structure(['id' => $structure]));
		$eMember['viewToolboxFavorites'] = $tools;

		// Sans build() : il jugerait chaque outil ajouté ouvert et sous le plafond, et le décor veut
		// exactement cette liste, y compris un outil fermé depuis ou un quatrième outil.
		\structure\MemberLib::update($eMember, ['viewToolboxFavorites']);

		\structure\MemberLib::clearCache();

	}

	/**
	 * Ce que la base porte, relu sans passer par la ligne gardée en mémoire.
	 */
	private function read(string $email, int $structure): ?array {

		return \structure\Member::model()
			->whereUser(\user\UserLib::getByEmail($email, ['id']))
			->whereStructure($structure)
			->getValue('viewToolboxFavorites');

	}

	/**
	 * L'étoile, comme `toolbox/favorite:doToggle` la joue pour la personne connectée. Rend les refus.
	 */
	private function toggle(\structure\Structure $eStructure, string $tool): array {

		$eMember = $eStructure->getMember();
		$eMember['structure'] = $eStructure;

		return $this->builds($eMember, ToolLib::applyFavorite($eMember['viewToolboxFavorites'] ?? [], $tool));

	}

	private function builds(\structure\Member $eMember, mixed $tools): array {

		$fw = new \FailWatch();
		$eMember->build(['viewToolboxFavorites'], ['viewToolboxFavorites' => $tools]);

		$fails = array_map(fn($fail) => $fail[1], $fw->get());

		if($fails === []) {
			\structure\MemberLib::update($eMember, ['viewToolboxFavorites']);
		}

		return $fails;

	}

	public function testStarTogglesAndKeepsOrder(): void {

		$this->pose(self::ADMIN, \structure\FixtureLib::F1, NULL);
		$eStructure = $this->connect(self::ADMIN, \structure\FixtureLib::F1);

		$this->assertEquals([], ToolLib::getFavorites($eStructure), 'une personne qui n\'a rien épinglé n\'a aucun outil au menu');

		$this->assertEquals([], $this->toggle($eStructure, ToolboxSetting::TOOL_WATER), 'le premier outil s\'épingle');
		$this->assertEquals([], $this->toggle($eStructure, ToolboxSetting::TOOL_RAIN), 'le deuxième aussi');

		$this->assertEquals([ToolboxSetting::TOOL_WATER, ToolboxSetting::TOOL_RAIN], $this->read(self::ADMIN, \structure\FixtureLib::F1), 'la base les porte dans l\'ordre où ils ont été épinglés, pas dans celui de l\'enum');
		$this->assertEquals([ToolboxSetting::TOOL_WATER, ToolboxSetting::TOOL_RAIN], ToolLib::getFavorites($eStructure), 'et le menu les lit dans cet ordre');
		$this->assertEquals([ToolboxSetting::TOOL_WATER, ToolboxSetting::TOOL_RAIN], \structure\MenuLib::getCategories($eStructure, 'toolbox'), 'le sous-menu de l\'onglet est cette liste');

		$this->assertEquals([], $this->toggle($eStructure, ToolboxSetting::TOOL_WATER), 'la même étoile retire l\'outil');
		$this->assertEquals([ToolboxSetting::TOOL_RAIN], $this->read(self::ADMIN, \structure\FixtureLib::F1), 'il a quitté la liste, l\'autre reste');

		$this->assertEquals([], $this->toggle($eStructure, ToolboxSetting::TOOL_WATER), 'et le remet');
		$this->assertEquals([ToolboxSetting::TOOL_RAIN, ToolboxSetting::TOOL_WATER], $this->read(self::ADMIN, \structure\FixtureLib::F1), 'un outil épinglé de nouveau passe à la fin');

		$this->assertEquals([], $this->toggle($eStructure, ToolboxSetting::TOOL_RAIN), 'le dernier outil se retire');
		$this->assertEquals([], $this->toggle($eStructure, ToolboxSetting::TOOL_WATER), 'jusqu\'au dernier');
		$this->assertEquals([], $this->read(self::ADMIN, \structure\FixtureLib::F1), 'la liste vidée reste une liste');

	}

	public function testFavoritesArePersonal(): void {

		$this->pose(self::ADMIN, \structure\FixtureLib::F1, NULL);
		$this->pose(self::PLANNING, \structure\FixtureLib::F1, [ToolboxSetting::TOOL_DENSITY]);
		$this->pose(self::ADMIN_OTHER, \structure\FixtureLib::F2, [ToolboxSetting::TOOL_CATALOG]);

		$eStructure = $this->connect(self::ADMIN, \structure\FixtureLib::F1);

		$this->assertEquals([], $this->toggle($eStructure, ToolboxSetting::TOOL_RAIN), 'l\'outil s\'épingle');

		$this->assertEquals(
			[[ToolboxSetting::TOOL_RAIN], [ToolboxSetting::TOOL_DENSITY], [ToolboxSetting::TOOL_CATALOG]],
			[$this->read(self::ADMIN, \structure\FixtureLib::F1), $this->read(self::PLANNING, \structure\FixtureLib::F1), $this->read(self::ADMIN_OTHER, \structure\FixtureLib::F2)],
			'seule la ligne de la personne change, ni celle d\'un autre membre de la structure ni celle d\'une autre structure'
		);

		$eStructure = $this->connect(self::PLANNING, \structure\FixtureLib::F1);

		$this->assertEquals([ToolboxSetting::TOOL_DENSITY], ToolLib::getFavorites($eStructure), 'un autre membre de la même structure lit les siens');

	}

	public function testFourthToolIsRefused(): void {

		$this->pose(self::ADMIN, \structure\FixtureLib::F1, [ToolboxSetting::TOOL_RAIN, ToolboxSetting::TOOL_WATER, ToolboxSetting::TOOL_DENSITY]);
		$eStructure = $this->connect(self::ADMIN, \structure\FixtureLib::F1);

		$this->assertEquals(3, ToolboxSetting::FAVORITES_MAX, 'le cas est monté sur un plafond de trois');

		$this->assertEquals(['Member::viewToolboxFavorites.tooMany'], $this->toggle($eStructure, ToolboxSetting::TOOL_CATALOG), 'le quatrième outil est refusé');
		$this->assertEquals([ToolboxSetting::TOOL_RAIN, ToolboxSetting::TOOL_WATER, ToolboxSetting::TOOL_DENSITY], $this->read(self::ADMIN, \structure\FixtureLib::F1), 'et la base garde les trois premiers');
		$this->assertEquals([ToolboxSetting::TOOL_RAIN, ToolboxSetting::TOOL_WATER, ToolboxSetting::TOOL_DENSITY], ToolLib::getFavorites($eStructure), 'comme la ligne gardée en mémoire');

		$this->assertEquals([], $this->toggle($eStructure, ToolboxSetting::TOOL_WATER), 'un outil se retire d\'un menu plein');
		$this->assertEquals([], $this->toggle($eStructure, ToolboxSetting::TOOL_CATALOG), 'et laisse sa place');
		$this->assertEquals([ToolboxSetting::TOOL_RAIN, ToolboxSetting::TOOL_DENSITY, ToolboxSetting::TOOL_CATALOG], $this->read(self::ADMIN, \structure\FixtureLib::F1), 'le nouvel outil ferme la liste');

	}

	public function testUnknownToolIsRefused(): void {

		$this->pose(self::ADMIN, \structure\FixtureLib::F1, [ToolboxSetting::TOOL_RAIN]);
		$eStructure = $this->connect(self::ADMIN, \structure\FixtureLib::F1);

		$eMember = $eStructure->getMember();
		$eMember['structure'] = $eStructure;

		$this->assertEquals(['Member::viewToolboxFavorites.tools'], $this->builds($eMember, [ToolboxSetting::TOOL_RAIN, 'compost']), 'un outil hors de l\'enum est refusé');
		$this->assertEquals(['Member::viewToolboxFavorites.tools'], $this->builds($eMember, [ToolboxSetting::TOOL_RAIN, ToolboxSetting::TOOL_RAIN]), 'un outil ne s\'épingle pas deux fois');
		$this->assertEquals(['Member::viewToolboxFavorites.tools'], $this->builds($eMember, [1 => ToolboxSetting::TOOL_RAIN, 3 => ToolboxSetting::TOOL_WATER]), 'la liste est une liste, sans clés');
		$this->assertEquals([ToolboxSetting::TOOL_RAIN], $this->read(self::ADMIN, \structure\FixtureLib::F1), 'aucun refus n\'a écrit');

	}

	/**
	 * Les paniers ne s'ouvrent qu'à qui gère une structure productrice : le membre au planning de F1 ne
	 * les épingle pas, son administratrice si.
	 */
	public function testClosedToolIsRefused(): void {

		$this->pose(self::PLANNING, \structure\FixtureLib::F1, NULL);
		$this->pose(self::ADMIN, \structure\FixtureLib::F1, NULL);

		$eStructure = $this->connect(self::PLANNING, \structure\FixtureLib::F1);

		if($this->assertDecorPresent($eStructure->acceptComposition() and $eStructure->canManage() === FALSE and $eStructure->canWrite(), 'un membre de F1 qui ne gère pas la structure, où les paniers s\'ouvrent à qui la gère') === FALSE) {
			return;
		}

		$this->assertEquals(['Member::viewToolboxFavorites.closed'], $this->toggle($eStructure, ToolboxSetting::TOOL_BASKET), 'les paniers lui sont refusés');
		$this->assertEquals(NULL, $this->read(self::PLANNING, \structure\FixtureLib::F1), 'et rien ne s\'écrit');
		$this->assertEquals([], $this->toggle($eStructure, ToolboxSetting::TOOL_RAIN), 'la pluviométrie passe');

		$eStructure = $this->connect(self::ADMIN, \structure\FixtureLib::F1);

		$this->assertEquals([], $this->toggle($eStructure, ToolboxSetting::TOOL_BASKET), 'les paniers s\'épinglent pour qui gère la structure');

	}

	/**
	 * L'outil fermé après coup : une personne a épinglé les paniers quand ils lui étaient ouverts, puis
	 * perd la gestion. L'outil reste sur sa ligne, le menu ne le lit plus, il ne prend pas de place dans
	 * le plafond, et l'étoile peut encore le retirer.
	 */
	public function testClosedToolLeavesTheMenu(): void {

		$this->pose(self::PLANNING, \structure\FixtureLib::F1, [ToolboxSetting::TOOL_BASKET, ToolboxSetting::TOOL_RAIN, ToolboxSetting::TOOL_WATER]);

		$eStructure = $this->connect(self::PLANNING, \structure\FixtureLib::F1);

		if($this->assertDecorPresent(ToolboxSetting::isOpen($eStructure, ToolboxSetting::TOOL_BASKET) === FALSE and ToolboxSetting::isOpen($eStructure, ToolboxSetting::TOOL_RAIN), 'un membre de F1 à qui les paniers sont fermés et la pluviométrie ouverte') === FALSE) {
			return;
		}

		$this->assertEquals([ToolboxSetting::TOOL_RAIN, ToolboxSetting::TOOL_WATER], ToolLib::getFavorites($eStructure), 'le menu ne lit que les outils ouverts');
		$this->assertEquals([ToolboxSetting::TOOL_RAIN, ToolboxSetting::TOOL_WATER], \structure\MenuLib::getCategories($eStructure, 'toolbox'), 'le sous-menu de l\'onglet ne mène pas aux paniers');

		$this->assertEquals([], $this->toggle($eStructure, ToolboxSetting::TOOL_DENSITY), 'l\'outil fermé ne compte pas dans le plafond : un troisième outil ouvert s\'épingle');
		$this->assertEquals([ToolboxSetting::TOOL_BASKET, ToolboxSetting::TOOL_RAIN, ToolboxSetting::TOOL_WATER, ToolboxSetting::TOOL_DENSITY], $this->read(self::PLANNING, \structure\FixtureLib::F1), 'la ligne garde l\'outil fermé, qui reviendra au menu s\'il se rouvre');

		$this->assertEquals(['Member::viewToolboxFavorites.tooMany'], $this->toggle($eStructure, ToolboxSetting::TOOL_CATALOG), 'le quatrième outil ouvert est refusé');

		$this->assertEquals([], $this->toggle($eStructure, ToolboxSetting::TOOL_BASKET), 'l\'étoile retire encore l\'outil fermé');
		$this->assertEquals([ToolboxSetting::TOOL_RAIN, ToolboxSetting::TOOL_WATER, ToolboxSetting::TOOL_DENSITY], $this->read(self::PLANNING, \structure\FixtureLib::F1), 'il a quitté la ligne');

	}

	/**
	 * « Ne plus utiliser cet outil » le retire du menu de chaque membre de la structure, et d'elle seule.
	 */
	public function testForgetRemovesTheToolFromEveryMember(): void {

		$this->pose(self::ADMIN, \structure\FixtureLib::F1, [ToolboxSetting::TOOL_RAIN, ToolboxSetting::TOOL_WATER]);
		$this->pose(self::PLANNING, \structure\FixtureLib::F1, [ToolboxSetting::TOOL_DENSITY, ToolboxSetting::TOOL_RAIN, ToolboxSetting::TOOL_CATALOG]);
		$this->pose(self::ADMIN_OTHER, \structure\FixtureLib::F2, [ToolboxSetting::TOOL_RAIN, ToolboxSetting::TOOL_WATER]);

		$eStructure = $this->connect(self::ADMIN, \structure\FixtureLib::F1);

		$this->assertEquals([ToolboxSetting::TOOL_RAIN, ToolboxSetting::TOOL_WATER], ToolLib::getFavorites($eStructure), 'le menu porte l\'outil avant le retrait');

		ToolLib::forget($eStructure, ToolboxSetting::TOOL_RAIN);

		$this->assertEquals(
			[[ToolboxSetting::TOOL_WATER], [ToolboxSetting::TOOL_DENSITY, ToolboxSetting::TOOL_CATALOG]],
			[$this->read(self::ADMIN, \structure\FixtureLib::F1), $this->read(self::PLANNING, \structure\FixtureLib::F1)],
			'l\'outil quitte la ligne des deux membres, leurs autres outils gardent leur ordre'
		);
		$this->assertEquals([ToolboxSetting::TOOL_RAIN, ToolboxSetting::TOOL_WATER], $this->read(self::ADMIN_OTHER, \structure\FixtureLib::F2), 'le membre d\'une autre structure garde le sien');
		$this->assertEquals([ToolboxSetting::TOOL_WATER], ToolLib::getFavorites($eStructure), 'le menu de la même requête ne le porte plus');

		ToolLib::forget($eStructure, ToolboxSetting::TOOL_RAIN);

		$this->assertEquals([ToolboxSetting::TOOL_WATER], $this->read(self::ADMIN, \structure\FixtureLib::F1), 'retirer un outil déjà retiré ne touche à rien');

	}

}
?>
