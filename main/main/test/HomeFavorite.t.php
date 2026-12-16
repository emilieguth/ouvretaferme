<?php
namespace main;

/**
 * Les structures favorites de l'accueil d'un compte, telles que `HomeLib::load()` les prépare, et les
 * deux questions que l'action qui écrit un favori pose à une adhésion.
 *
 * Une favorite porte ses raccourcis, lus dans sa base ; une structure qui ne l'est pas n'ouvre aucune
 * base. Un compte qui n'a qu'une structure de producteur la garde en grand quel que soit son favori.
 *
 * Décor : les comptes de `FixtureLib::USERS`, dont les favoris sont écrits dans la transaction, comme les
 * adhésions qu'un cas ajoute à celles du décor pour atteindre le nombre de structures qu'il éprouve.
 *
 * Lancement : dev/test package=main file=HomeFavorite
 */
class HomeFavoriteTest extends \dev\TransactionTest {

	const SEVERAL = 'decor.c.admin@example.org';

	protected function getTransactionModel(): \ModuleModel {
		return \structure\Member::model();
	}

	const SHORTCUT = 'structure-shortcut-bank';

	/**
	 * F7 et F8 portent le même raccourci, que le compte éteint sur F7 seule. Le réglage vit dans la
	 * base de F7 : lue sur la base restée ouverte par F6, sa voisine d'avant dans la boucle, F7
	 * garderait le raccourci, et un réglage retenu d'une structure à l'autre l'éteindrait sur F8.
	 */
	public function testAFavoriteReadsItsOwnDatabase(): void {

		$favorites = [\structure\FixtureLib::F6, \structure\FixtureLib::F7, \structure\FixtureLib::F8];

		$data = $this->getHome(self::SEVERAL, array_reverse($favorites));

		$this->assertEquals($favorites, $data->cStructureFavorite->getIds(), "les favorites suivent l'ordre des structures de l'accueil, pas celui de l'écriture");

		if($data->cStructureFavorite->getIds() !== $favorites) {
			return;
		}

		$this->assertEquals([TRUE, TRUE], [$this->hasShortcut($data, \structure\FixtureLib::F7), $this->hasShortcut($data, \structure\FixtureLib::F8)], "le décor donne le raccourci à F7 et à F8, sans quoi la suite ne prouve rien");

		$eStructure = $data->cStructureFavorite[\structure\FixtureLib::F7];

		// Écrit dans la base de F7, hors de la transaction du test, qui ne tient que la base commune.
		\dashboard\PreferenceLib::updateHidden($eStructure, self::SHORTCUT, TRUE);

		try {

			$data = $this->getHome(self::SEVERAL, $favorites);

			$this->assertEquals(FALSE, $this->hasShortcut($data, \structure\FixtureLib::F7), "F7 lit son réglage dans sa base");
			$this->assertEquals(TRUE, $this->hasShortcut($data, \structure\FixtureLib::F8), "F8 ne reçoit pas le réglage de F7");

			$this->assertEquals(TRUE, $data->ccStructureHome[\structure\Structure::PRODUCER]->offsetExists(\structure\FixtureLib::F7), "une favorite reste parmi les structures de l'accueil");
			$this->assertEquals(TRUE, $data->eStructureHome->empty(), "plusieurs structures, aucune ne tient lieu d'accueil");

		} finally {
			$this->forget($eStructure);
		}

	}

	public function testNoFavoriteOpensNoDatabase(): void {

		\structure\Structure::resetConnected();

		$data = $this->getHome(self::SEVERAL, []);

		$this->assertEquals(TRUE, $data->cStructureFavorite->empty(), "aucun favori, aucune structure en grand");

		try {
			\structure\Structure::getConnected();
			$connected = TRUE;
		} catch(\Exception) {
			$connected = FALSE;
		}

		$this->assertEquals(FALSE, $connected, "aucun favori, aucune base de structure ouverte");

		$data = $this->getHome(self::SEVERAL, [\structure\FixtureLib::F6]);

		$this->assertEquals(\structure\FixtureLib::F6, \structure\Structure::getConnected()['id'], "le contrôle sait voir une base ouverte");

	}

	public function testAFavoriteLeavesTheLauncher(): void {

		$data = $this->getHome(self::SEVERAL, [\structure\FixtureLib::F6]);

		$cStructureProducer = $data->ccStructureLauncher[\structure\Structure::PRODUCER];

		$this->assertEquals(FALSE, $cStructureProducer->offsetExists(\structure\FixtureLib::F6), "la favorite sort du lanceur");
		$this->assertEquals(TRUE, $cStructureProducer->offsetExists(\structure\FixtureLib::F7), "les autres y restent");
		$this->assertEquals(TRUE, $data->ccStructureHome[\structure\Structure::PRODUCER]->offsetExists(\structure\FixtureLib::F6), "l'en-tête et le menu du compte la gardent");
		$this->assertEquals(\structure\Structure::PRODUCER, array_key_first($data->ccStructureLauncher->getArrayCopy()), "les fermes ouvrent le lanceur");

	}

	public function testASingleStructureStaysTheHome(): void {

		foreach([[\structure\FixtureLib::F5], []] as $favorites) {

			$data = $this->getHome('decor.f5.admin@example.org', $favorites);

			$this->assertEquals(\structure\FixtureLib::F5, $data->eStructureHome['id'], "une seule structure de producteur, elle tient lieu d'accueil");
			$this->assertEquals(TRUE, $data->cStructureFavorite->empty(), "et ne se présente pas une seconde fois en favorite");

		}

	}

	/**
	 * Jusqu'à trois structures sur l'accueil, celles qui peuvent l'être sont toutes en grand, favori écrit
	 * ou non : AMAP, groupe et ferme.
	 */
	public function testUpToThreeStructuresAreAllPresented(): void {

		foreach([[], [\structure\FixtureLib::A1]] as $favorites) {

			$data = $this->getHome('decor.a1.referent@example.org', $favorites);

			$this->assertEquals(FALSE, $data->hasFavorites, "une AMAP seule, aucun favori à régler");
			$this->assertEquals([\structure\FixtureLib::A1], $data->cStructureFavorite->getIds(), "l'AMAP est en grand, favori écrit ou non");
			$this->assertEquals([], $data->cStructureFavorite[\structure\FixtureLib::A1]['shortcuts'], "sans raccourcis, sa base restant fermée");

		}

		// Le décor ne fait le conseiller membre que de G3 : une ferme et un second groupe s'y ajoutent.
		$this->join('decor.g3.conseiller@example.org', \structure\FixtureLib::F3, 'admin');
		$this->join('decor.g3.conseiller@example.org', \structure\FixtureLib::G4, 'advisor');

		$data = $this->getHome('decor.g3.conseiller@example.org', []);

		$this->assertEquals(FALSE, $data->hasFavorites, "trois structures, aucun favori à régler");
		$this->assertEquals(3, $data->cStructureFavorite->count(), "la ferme et les deux groupes sont en grand sans favori écrit");
		$this->assertEquals(TRUE, $data->ccStructureLauncher->empty(), "le lanceur n'a plus rien à ranger");

	}

	/** À partir de quatre structures, seules les favorites sont en grand. */
	public function testFromFourStructuresOnlyFavoritesArePresented(): void {

		// Le décor fait le compte membre de F2 et de G3 : trois structures s'y ajoutent.
		$this->join('decor.f2.admin@example.org', \structure\FixtureLib::F3, 'admin');
		$this->join('decor.f2.admin@example.org', \structure\FixtureLib::G4, 'member');
		$this->join('decor.f2.admin@example.org', \structure\FixtureLib::G5, 'member');

		$data = $this->getHome('decor.f2.admin@example.org', [\structure\FixtureLib::G3]);

		$this->assertEquals(TRUE, $data->hasFavorites, "cinq structures, le favori trie");
		$this->assertEquals([\structure\FixtureLib::G3], $data->cStructureFavorite->getIds(), "un réseau mis en favori est en grand, seul");

	}

	/**
	 * Un référent d'AMAP qui n'en est pas administrateur et qu'aucune ferme ne rattache n'a aucun écran de
	 * l'AMAP qui lui soit ouvert : son icône ne mène nulle part plutôt qu'à un refus.
	 */
	public function testAnAmapWithoutDoorHasNoLink(): void {

		$data = $this->getHome('decor.a1.referent@example.org', []);

		$eStructureAmap = new \structure\Structure();

		foreach($data->ccStructureHome as $cStructure) {
			if($cStructure->offsetExists(\structure\FixtureLib::A1)) {
				$eStructureAmap = $cStructure[\structure\FixtureLib::A1];
			}
		}

		$this->assertEquals(TRUE, $eStructureAmap->notEmpty(), "l'AMAP est dans les structures du compte");
		$this->assertEquals(FALSE, $eStructureAmap->canManage(), "le compte ne la gère pas");
		$this->assertEquals(NULL, HomeUi::getAppUrl($eStructureAmap), "son icône n'a pas de lien");

	}

	/**
	 * `doUpdateFavorite` valide `canSelf` puis `acceptFavorite` sur l'adhésion désignée par le POST.
	 */
	public function testTheActionRefusesAnotherAccountsMembership(): void {

		$this->setOnline(self::SEVERAL);

		$this->assertEquals(TRUE, $this->getMember(self::SEVERAL, \structure\FixtureLib::F6)->canSelf(), "sa propre adhésion");
		$this->assertEquals(TRUE, $this->getMember(self::SEVERAL, \structure\FixtureLib::F6)->acceptFavorite(), "à une structure de producteur, qui se met en favori");
		$this->assertEquals(FALSE, $this->getMember('decor.f5.admin@example.org', \structure\FixtureLib::F5)->canSelf(), "l'adhésion d'un autre compte est refusée");

		$this->setOnline('decor.a1.referent@example.org');

		$eMember = $this->getMember('decor.a1.referent@example.org', \structure\FixtureLib::A1);

		$this->assertEquals(TRUE, $eMember->canSelf(), "sa propre adhésion à une AMAP");
		$this->assertEquals(TRUE, $eMember->acceptFavorite(), "se met en favori comme une ferme");

	}

	/**
	 * Une adhésion de plus du compte, écrite par le Lib dans la transaction, sous le rôle `$role` de la structure.
	 */
	private function join(string $email, int $structure, string $role): void {

		$eStructure = \structure\StructureLib::getById($structure, ['id', 'type']);

		$eRole = \structure\Role::model()
			->select('id')
			->whereStructure($eStructure)
			->whereFqn($role)
			->get();

		if($this->assertDecorPresent($eRole->notEmpty(), 'la structure #'.$structure.' porte le rôle '.$role) === FALSE) {
			return;
		}

		$fw = new \FailWatch();

		\structure\MemberLib::create(new \structure\Member([
			'user' => \user\UserLib::getByEmail($email),
			'structure' => $eStructure,
			'role' => $eRole,
			'status' => \structure\Member::IN,
		]));

		$fw->validate();

	}

	/** L'adhésion telle que l'action la reçoit, sa structure relue avec son type. */
	private function getMember(string $email, int $structure): \structure\Member {

		$eMember = \structure\Member::model()
			->select(\structure\Member::getSelection())
			->whereUser(\user\UserLib::getByEmail($email))
			->whereStructure($structure)
			->get();

		$eMember['structure'] = \structure\StructureLib::getById($structure, ['id', 'type']);

		return $eMember;

	}

	private function setOnline(string $email): \user\User {

		\user\ConnectionLib::setOnline(\user\UserLib::getByEmail($email));
		\structure\MemberLib::clearCache();

		return \user\ConnectionLib::getOnline();

	}

	/**
	 * L'accueil d'un compte du décor dont les favoris sont exactement `$favorites`, écrits par le Lib
	 * comme l'action les écrit.
	 */
	private function getHome(string $email, array $favorites): \stdClass {

		$eUser = $this->setOnline($email);

		$cMember = \structure\Member::model()
			->select(['id', 'structure'])
			->whereUser($eUser)
			->getCollection();

		foreach($cMember as $eMember) {
			$eMember['favorite'] = in_array($eMember['structure']['id'], $favorites, TRUE);
			\structure\MemberLib::update($eMember, ['favorite']);
		}

		$data = new \stdClass();
		$data->eUserOnline = $eUser;
		$data->ccStructureUser = \structure\StructureLib::getOnline();
		$data->nStructureUser = $data->ccStructureUser->countByDepth();

		HomeLib::load($data);

		return $data;

	}

	private function hasShortcut(\stdClass $data, int $structure): bool {
		return array_key_exists(self::SHORTCUT, $data->cStructureFavorite[$structure]['shortcuts']);
	}

	/** Retire le réglage que le test a posé dans la base de la structure, comme le Lib le retire. */
	private function forget(\structure\Structure $eStructure): void {

		\structure\StructureLib::connectDatabase($eStructure);

		$cPreference = \dashboard\Preference::model()
			->select('id')
			->whereUser(\user\ConnectionLib::getOnline())
			->whereStructure($eStructure)
			->getCollection();

		foreach($cPreference as $ePreference) {
			\dashboard\PreferenceLib::delete($ePreference);
		}

	}

}
?>
