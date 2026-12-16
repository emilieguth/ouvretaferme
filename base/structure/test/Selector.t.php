<?php
namespace structure;

/**
 * La liste du sélecteur de structure, chargée à l'ouverture par `structure/selector`
 * (7A, décidé le 2026-10-03).
 *
 * Cinq promesses :
 * - la route ne rend que les structures du compte : une structure hors du compte et un univers hors de
 *   la liste fermée sont refusés ;
 * - le lien vers l'accueil du compte ne s'offre qu'à partir de deux structures, celui de la communauté dès une,
 *   quand elle est ouverte au compte ;
 * - jusqu'à dix structures, pas de recherche ; au-delà, le champ que le script écoute, et la ligne qu'il
 *   montre sur une recherche vaine ;
 * - en tête, six lignes au plus : les favorites dans l'ordre de l'accueil, puis les récentes, la courante
 *   si elle n'est pas favorite et les dernières visitées sans aucune favorite, sans bourrage par les jamais
 *   visitées ; la courante y reste toujours, même au-delà de six favorites ;
 * - la route ne coûte aucune requête de plus qu'une page vide, et n'ouvre aucune base de structure.
 *
 * Aucune écriture : les comptes viennent du décor (`FixtureLib`), et les favoris, les dates de visite et
 * les fermes qui manquent à un grand compte sont posés en mémoire (`MemberLib::getOnline()`), que la route lit sans requête. Le compte en
 * ligne et les mémoïsations sont rendus à la fin.
 *
 * Lancement : dev/test package=structure file=Selector
 */
class SelectorTest extends \Test {

	/** Le compte d'une ferme du décor, qui en a d'autres hors de lui. */
	const FEW = 'decor.f1.admin@example.org';

	/** Une seule structure : pas de lien vers l'accueil. */
	const ONE = 'decor.f1.planning@example.org';

	/** Deux structures, le seuil du lien vers l'accueil. */
	const TWO = 'decor.f4.admin@example.org';

	/** Des fermes et des groupes, que `complete()` porte au-delà de dix : la liste avec recherche, et ramenée à dix, sans. */
	const MANY = 'decor.c.admin@example.org';

	/** Le premier identifiant des fermes ajoutées en mémoire, au-delà de tous ceux de la base. */
	const ADDED = 4000000000;

	private \user\User $eUserInitial;

	public function init(): void {
		$this->eUserInitial = \user\ConnectionLib::getOnline();
	}

	public function finalize(): void {

		$this->forgetConnection();
		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	public function testAStructureOutsideTheAccountIsRefused(): void {

		$data = $this->getData(self::FEW);
		$outside = \structure\Structure::model()
			->select('id')
			->whereId('NOT IN', $this->getIds($data->ccStructureUser))
			->whereType(Structure::PRODUCER)
			->get();

		$this->assertTrue($outside->notEmpty(), 'le décor porte une structure hors du compte');
		$this->assertTrue($this->run($data, ['structure' => $outside['id']]) instanceof \NotExpectedAction, 'une structure hors du compte est refusée');

	}

	public function testASectionOutsideTheListIsRefused(): void {

		$data = $this->getData(self::FEW);

		$this->assertTrue($this->run($data, ['structure' => $this->getOpen($data), 'section' => 'dashboard']) instanceof \NotExpectedAction, 'un univers hors de la liste fermée est refusé');
		$this->assertTrue($this->run($data, ['structure' => $this->getOpen($data), 'section' => 'production']) instanceof \ViewAction, 'un univers de la liste passe');
		$this->assertTrue($this->run($data, ['structure' => $this->getOpen($data)]) instanceof \ViewAction, 'sans univers, la route passe');

	}

	public function testHomeIsOfferedFromTwoStructures(): void {

		$data = $this->getData(self::ONE);
		$this->run($data, ['structure' => $this->getOpen($data)]);
		$this->assertEquals(FALSE, $data->home, 'une structure, pas de lien vers l\'accueil');

		$data = $this->getData(self::TWO);
		$this->run($data, ['structure' => $this->getOpen($data)]);
		$this->assertEquals(2, $data->cStructureOwn->count() + $data->cStructureCommunity->count(), 'le compte a deux structures');
		$this->assertEquals(TRUE, $data->home, 'deux structures, le lien vers l\'accueil');

	}

	public function testFromOneStructureTheOpenCommunityIsOffered(): void {

		$openBefore = \main\MainSetting::$forumOpen;

		try {

			foreach([TRUE, FALSE] as $open) {

				\main\MainSetting::$forumOpen = fn(\user\User $eUser): bool => $open;

				// Sans le package forum, la communauté reste fermée, closure ouverte ou non.
				$offered = ($open and \structure\StructureSetting::hasForumPackage());

				$data = $this->getData(self::ONE);
				$this->run($data, ['structure' => $this->getOpen($data)]);

				// La vue même que la route rend, qui passe `community` à la liste.
				$view = $this->getView('structure/selector', 'index');
				$template = new \AjaxTemplate();
				new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);
				$html = json_encode($template->formatInstructions(), JSON_UNESCAPED_SLASHES);

				$this->assertEquals(FALSE, $data->home, 'une structure, pas de lien vers l\'accueil');
				$url = \main\ForumUi::url('home');
				$this->assertEquals($offered, $url !== NULL and str_contains($html, $url), $offered ? 'la communauté ouverte s\'offre dès une structure' : 'fermée, elle ne s\'offre pas');

			}

		} finally {
			\main\MainSetting::$forumOpen = $openBefore;
		}

	}

	public function testFromTheCommunityOnlyTheCommunityListChanges(): void {

		$openBefore = \main\MainSetting::$forumOpen;

		try {

			foreach([TRUE, FALSE] as $open) {

				\main\MainSetting::$forumOpen = fn(\user\User $eUser): bool => $open;

				// Sans le package forum, la communauté reste fermée, closure ouverte ou non.
				$offered = ($open and \structure\StructureSetting::hasForumPackage());

				$data = $this->getData(self::TWO);
				$this->run($data, ['structure' => $this->getOpen($data)]);
				$this->assertEquals(FALSE, $data->fromCommunity, 'sans le paramètre, la liste est celle d\'une ferme');
				$farm = $this->renderView($data);
				$this->assertTrue(str_contains($farm, json_encode(new SelectorUi()->get($data->eStructure, $data->cStructureOwn, $data->cStructureCommunity, $data->cStructureFavorite, $data->cStructureRecent, $data->home, $data->search, $data->community), JSON_UNESCAPED_SLASHES)), 'sans le paramètre, la vue rend la liste d\'avant le paramètre');

				$data = $this->getData(self::TWO);
				$this->run($data, ['structure' => $this->getOpen($data), 'communaute' => '1']);
				$this->assertEquals($offered, $data->fromCommunity, $offered ? 'depuis la communauté ouverte, la liste est la sienne' : 'communauté fermée, le paramètre ne compte pas');
				$this->assertEquals($offered === FALSE, $this->renderView($data) === $farm, $offered ? 'depuis la communauté, la liste change' : 'communauté fermée, la liste ne change pas');

			}

		} finally {
			\main\MainSetting::$forumOpen = $openBefore;
		}

	}

	public function testUpToTenTheListHasNoSearch(): void {

		$data = $this->getData(self::MANY);
		$this->complete($data);
		$this->limit($data, SelectorUi::SEARCH);
		$this->run($data, ['structure' => $this->getOpen($data)]);

		$this->assertEquals(SelectorUi::SEARCH, $data->nStructureUser, 'le compte a dix structures, le seuil');
		$this->assertEquals(FALSE, $data->search, 'dix structures, pas de recherche');

	}

	public function testBeyondTenTheListCarriesSearchRecentAndGroups(): void {

		$data = $this->getData(self::MANY);
		$this->complete($data);
		$this->run($data, ['structure' => $this->getOpen($data)]);

		$this->assertEquals(TRUE, $data->nStructureUser > SelectorUi::SEARCH, 'le compte a plus de dix structures');
		$this->assertEquals(TRUE, $data->search, 'la recherche est due');

		$html = $this->render($data);

		$this->assertEquals(1, substr_count($html, 'class="structure-selector-search" data-dropdown-keep'), 'le champ est là, et un clic dedans ne referme pas la liste');
		$this->assertEquals(1, substr_count($html, 'structure-selector-empty'), 'la ligne d\'une recherche vaine est là');

	}

	public function testWithoutFavoriteTheRecentAreTheCurrentThenTheVisited(): void {

		$data = $this->getData(self::MANY);
		$this->complete($data);
		$open = $this->getOpen($data);

		$ids = array_values(array_diff($this->getIds($data->ccStructureUser, communities: FALSE), [$open]));

		if($this->assertDecorPresent(count($ids) >= SelectorUi::TOP, 'le compte a de quoi remplir la tête et en laisser') === FALSE) {
			return;
		}

		$this->setMembers([], [
			$ids[0] => '2026-09-01 10:00:00',
			$ids[1] => '2026-09-03 10:00:00',
			$ids[2] => '2026-09-02 10:00:00',
		]);

		$this->run($data, ['structure' => $open]);

		$this->assertEquals([], $data->cStructureFavorite->getIds(), 'aucune favorite');
		$this->assertEquals([$open, $ids[1], $ids[2], $ids[0]], $data->cStructureRecent->getIds(), 'la courante, puis les visitées de la plus récente à la plus ancienne, sans bourrage');

		$visited = [];

		foreach([3, 4, 5, 0, 1, 2] as $position => $index) {
			$visited[$ids[$index]] = '2026-09-'.sprintf('%02d', 10 + $position).' 10:00:00';
		}

		$this->setMembers([], $visited);
		$this->run($data, ['structure' => $open]);

		$this->assertEquals(SelectorUi::TOP, $data->cStructureRecent->count(), 'les récentes s\'arrêtent à '.SelectorUi::TOP);
		$this->assertEquals($open, $data->cStructureRecent->first()['id'], 'la courante reste en tête');

	}

	public function testFavoritesComeFirstInTheOrderOfTheHome(): void {

		$data = $this->getData(self::MANY);
		$this->complete($data);
		$open = $this->getOpen($data);

		// Les groupes avant les fermes dans la collection : l'ordre de l'accueil, fermes d'abord, ne peut
		// alors venir que de `StructureLib::sortTypes()`.
		if($this->assertDecorPresent($data->ccStructureUser->offsetExists(Structure::COMMUNITY), 'le compte a un groupe') === FALSE) {
			return;
		}

		$ccStructure = new \Collection()->setDepth(2);
		$ccStructure[Structure::COMMUNITY] = $data->ccStructureUser[Structure::COMMUNITY];

		foreach($data->ccStructureUser as $type => $cStructure) {
			if($type !== Structure::COMMUNITY) {
				$ccStructure[$type] = $cStructure;
			}
		}

		$data->ccStructureUser = $ccStructure;

		$community = $data->ccStructureUser[Structure::COMMUNITY]->first()['id'];
		$ids = array_values(array_diff($this->getIds($data->ccStructureUser, communities: FALSE), [$open]));

		$this->setMembers([$community, $open], [
			$community => '2026-09-20 10:00:00',
			$ids[0] => '2026-09-01 10:00:00',
			$ids[1] => '2026-09-02 10:00:00',
			$ids[2] => '2026-09-03 10:00:00',
			$ids[3] => '2026-09-04 10:00:00',
			$ids[4] => '2026-09-05 10:00:00',
		]);

		$this->run($data, ['structure' => $open]);

		$this->assertEquals([$open, $community], $data->cStructureFavorite->getIds(), 'la ferme courante, favorite, puis le groupe favori');
		$this->assertEquals([$ids[4], $ids[3], $ids[2], $ids[1]], $data->cStructureRecent->getIds(), 'les récentes complètent jusqu\'à '.SelectorUi::TOP.', sans le groupe favori pourtant visité le dernier');

	}

	public function testBeyondSixFavoritesTheCurrentStays(): void {

		$data = $this->getData(self::MANY);
		$this->complete($data);
		$open = $this->getOpen($data);

		// La première ouverture donne les fermes qui ont une adresse, dans l'ordre de la page.
		$this->setMembers([], []);
		$this->run($data, ['structure' => $open]);

		$producers = array_values(array_diff($data->cStructureOwn->find(fn(Structure $e) => $e->isProducer())->getIds(), [$open]));

		if($this->assertDecorPresent(count($producers) >= 8, 'le compte a huit fermes de plus que la courante') === FALSE) {
			return;
		}

		$this->setMembers(array_slice($producers, 0, 7), []);
		$this->run($data, ['structure' => $open]);

		$this->assertEquals(array_slice($producers, 0, SelectorUi::TOP - 1), $data->cStructureFavorite->getIds(), 'cinq favorites, la sixième place reste à la courante non favorite');
		$this->assertEquals([$open], $data->cStructureRecent->getIds(), 'la courante ouvre les récentes');

		$this->setMembers(array_slice($producers, 0, 8), []);
		$this->run($data, ['structure' => $producers[7]]);

		$this->assertEquals([...array_slice($producers, 0, SelectorUi::TOP - 1), $producers[7]], $data->cStructureFavorite->getIds(), 'la courante, huitième favorite, reste à sa place, et la sixième sort');
		$this->assertEquals([], $data->cStructureRecent->getIds(), 'plus de place pour les récentes');

		// Une courante favorite qui n'a pas de ligne dans la liste ne garde aucune place.
		$eStructureCurrent = $data->cStructureOwn[$producers[7]];

		$ccStructure = new \Collection()->setDepth(2);
		$ccStructure[Structure::PRODUCER] = $data->cStructureOwn->find(fn(Structure $e) => ($e->isProducer() and $e->is($eStructureCurrent) === FALSE));

		$cStructureFavorite = MemberLib::getFavorite($eStructureCurrent, $ccStructure, SelectorUi::TOP);

		$this->assertEquals(array_slice($producers, 0, SelectorUi::TOP), $cStructureFavorite->getIds(), 'la courante favorite sans ligne laisse les six places aux autres');

	}

	public function testTheRouteCostsNoQueryAndOpensNoStructureDatabase(): void {

		$data = $this->getData(self::MANY);
		$open = $this->getOpen($data);

		// Le premier passage remplit les mémoïsations que la page lit, comme `Page.l.php` le fait avant elle.
		$this->run($data, ['structure' => $open, 'section' => 'production']);

		$connected = $this->getConnectedId();
		$before = $this->countSelects();

		$this->run($data, ['structure' => $open, 'section' => 'production']);
		$this->render($data);

		$this->assertEquals(0, $this->countSelects() - $before, 'la liste ne lit rien que la page n\'ait déjà en mémoire');
		$this->assertEquals($connected, $this->getConnectedId(), 'aucune base de structure n\'est ouverte');

	}

	/**
	 * Ce que `Page.l.php` charge pour le compte avant la page : le constructeur commun s'arrête en ligne de
	 * commande, la donnée est donc posée ici.
	 */
	private function getData(string $email): \stdClass {

		$this->forgetConnection();

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail($email)
			->get();

		if($eUser->empty()) {
			throw new \Exception('Compte '.$email.' introuvable : monte le décor par dev/test package=structure file=Fixture');
		}

		\user\ConnectionLib::setOnline($eUser);

		$data = new \stdClass();
		$data->isLogged = TRUE;
		$data->eUserOnline = $eUser;
		$data->ccStructureUser = StructureLib::getOnline();
		$data->nStructureUser = $data->ccStructureUser->countByDepth();

		return $data;

	}

	/**
	 * Le compte porté à plus de dix fermes, en mémoire : chaque ferme ajoutée est la ferme ouverte et son adhésion sous
	 * un identifiant que la base n'a pas. Le décor n'en promet pas autant, et celles qu'une recette ajoute au compte
	 * partent avec elle.
	 */
	private function complete(\stdClass $data): void {

		$eStructure = $data->ccStructureUser[Structure::PRODUCER][$this->getOpen($data)];

		$cMember = MemberLib::getActiveByUser($data->eUserOnline);
		$eMember = $cMember[$eStructure['id']];

		// Une copie : la collection lue est celle que `StructureLib::getOnline()` garde pour tout le processus.
		$ccStructure = new \Collection()->setDepth(2);

		foreach($data->ccStructureUser as $type => $cStructure) {
			$ccStructure[$type] = $cStructure->find(fn() => TRUE);
		}

		for($id = self::ADDED; $ccStructure[Structure::PRODUCER]->count() <= SelectorUi::SEARCH; $id++) {

			$eStructureAdded = clone $eStructure;
			$eStructureAdded['id'] = $id;

			$eMemberAdded = clone $eMember;
			$eMemberAdded['structure'] = $eStructureAdded;

			$ccStructure[Structure::PRODUCER][$id] = $eStructureAdded;
			$cMember[$id] = $eMemberAdded;

		}

		$data->ccStructureUser = $ccStructure;
		$data->nStructureUser = $ccStructure->countByDepth();

	}

	/**
	 * Le compte réduit à ses `$count` premières structures, tel que `Page.l.php` le chargerait pour un compte
	 * qui n'a qu'elles. Le nombre de structures d'un compte du décor n'est borné par rien, chaque recette
	 * pouvant y ajouter les siennes : un seuil se vérifie sur un nombre que le test pose lui-même.
	 */
	private function limit(\stdClass $data, int $count): void {

		$kept = 0;
		$ccStructure = new \Collection()->setDepth(2);

		foreach($data->ccStructureUser as $type => $cStructure) {

			$cStructureKept = $cStructure->find(function() use (&$kept, $count) {
				return ($kept++ < $count);
			});

			if($cStructureKept->notEmpty()) {
				$ccStructure[$type] = $cStructureKept;
			}

		}

		$data->ccStructureUser = $ccStructure;
		$data->nStructureUser = $ccStructure->countByDepth();

	}

	private function run(\stdClass $data, array $get): \Action {

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'GET');

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$getBefore = $_GET;
		$_GET = $get;

		try {
			// La page suit la convention package/page et ne figure pas dans les routes déclarées :
			// getCompatiblePages() ne la trouve pas, getPages() la résout.
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'structure/selector'), $data);
		} catch(\Action $action) {
			return $action;
		} finally {
			$_GET = $getBefore;
			$method->setValue(NULL, $methodBefore);
		}

		throw new \Exception('La route structure/selector n\'a levé aucune action');

	}

	// La vue même que la route rend, en instructions encodées.
	private function renderView(\stdClass $data): string {

		$view = $this->getView('structure/selector', 'index');
		$template = new \AjaxTemplate();
		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);

		return json_encode($template->formatInstructions(), JSON_UNESCAPED_SLASHES);

	}

	private function render(\stdClass $data): string {
		return new SelectorUi()->get($data->eStructure, $data->cStructureOwn, $data->cStructureCommunity, $data->cStructureFavorite, $data->cStructureRecent, $data->home, $data->search);
	}

	private function getOpen(\stdClass $data): int {

		$ids = $this->getIds($data->ccStructureUser, communities: FALSE);

		if(in_array(FixtureLib::F1, $ids, TRUE)) {
			return FixtureLib::F1;
		} else {
			return $ids[0];
		}

	}

	private function getIds(\Collection $ccStructure, bool $communities = TRUE): array {

		$ids = [];

		foreach($ccStructure as $cStructure) {
			foreach($cStructure as $eStructure) {
				if($communities or $eStructure->isCommunity() === FALSE) {
					$ids[] = $eStructure['id'];
				}
			}
		}

		return $ids;

	}

	/**
	 * Les favoris et les dates de visite posés sur les adhésions en mémoire, que la route lit sans requête :
	 * toutes les autres repartent sans favori ni visite.
	 */
	private function setMembers(array $favorites, array $visited): void {

		foreach(MemberLib::getOnline() as $eMember) {
			$eMember['favorite'] = in_array($eMember['structure']['id'], $favorites, TRUE);
			$eMember['visitedAt'] = $visited[$eMember['structure']['id']] ?? NULL;
		}

	}

	private function countSelects(): int {
		return (int)Structure::model()->pdo()->query('SHOW SESSION STATUS LIKE "Com_select"')->fetch()['Value'];
	}

	/** L'identifiant de la structure dont la base est ouverte, ou NULL si aucune ne l'est. */
	private function getConnectedId(): ?int {

		try {
			return Structure::getConnected()['id'];
		} catch(\Exception) {
			return NULL;
		}

	}

	/** Les mémoïsations de membre et de structure d'un compte survivraient au suivant dans le même processus. */
	private function forgetConnection(): void {

		foreach([Structure::class, ConfigurationLib::class, FeatureLib::class, MemberLib::class, StructureLib::class] as $class) {

			foreach(new \ReflectionClass($class)->getProperties(\ReflectionProperty::IS_STATIC) as $property) {

				if($property->getDeclaringClass()->getName() === $class and $property->hasDefaultValue()) {
					$property->setValue(NULL, $property->getDefaultValue());
				}

			}

		}

	}

}
?>
