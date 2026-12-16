<?php
namespace main;

/**
 * La partie communauté de l'accueil connecté ne se prépare que pour un compte à qui la communauté se promeut
 * (`ForumLib::isPromoted()`, que `PageLib` pose dans `hasCommunityHome`) : ouverte au compte (`forum/OpenProd`, que main
 * ne nomme pas, la communauté étant fermée à la publication) et promue (`MainSetting::$forumPromoted`). La production
 * ne la promeut pas avant l'ouverture de la Discussion : l'accueil n'y lit rien de la communauté (`communityHome` à NULL)
 * et garde l'espace client. Promue, l'accueil prépare ses projets, ses instantanés et ses derniers sujets.
 *
 * Un producteur qui crée sa première structure (`HomeLib::load()`, `isStructureCreate`) a l'accueil pour seul parcours
 * de création : la partie communauté ne s'y prépare pas, même ouverte, et revient dès qu'il a une structure. Ce parcours
 * offre d'entrer dans la communauté sans structure seulement quand elle est ouverte au compte (`canJoinCommunity`).
 *
 * `PageLib` ne pose pas `hasCommunityHome` en ligne de commande : le cas le pose comme `PageLib` le poserait.
 *
 * Sans le package forum, comme dans la copie publique du dépôt, la communauté n'est ouverte à personne, quoi que
 * réponde `MainSetting::$forumOpen` : l'accueil ouvert reste alors celui sans communauté.
 *
 * Lancement : dev/test package=main file=HomeCommunity
 */
class HomeCommunityTest extends \Test {

	/** Planification de la ferme F1 du décor, producteur, hors de l'équipe */
	const EMAIL = 'decor.f1.planning@example.org';

	/** Producteur sorti de l'équipe de F4, sans plus aucune structure : l'accueil lui ouvre la création */
	const EMAIL_CREATE = 'decor.f4.sorti@example.org';

	private \user\User $eUserInitial;
	private \Closure $forumOpenInitial;
	private bool $forumPromotedInitial;

	public function init(): void {
		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->forumOpenInitial = MainSetting::$forumOpen;
		$this->forumPromotedInitial = MainSetting::$forumPromoted;
	}

	public function setUp(): void {
		MainSetting::$forumPromoted = TRUE;
	}

	public function finalize(): void {
		\user\ConnectionLib::setOnline($this->eUserInitial);
		MainSetting::$forumOpen = $this->forumOpenInitial;
		MainSetting::$forumPromoted = $this->forumPromotedInitial;
	}

	/**
	 * La communauté ouverte au compte mais sans promotion, comme en production avant l'ouverture de la Discussion :
	 * l'accueil et le parcours de création ne la nomment pas. Les annonces du salon des nouveautés, elles, se lisent
	 * encore à la place du blog (`forum/SpaceOfficial`).
	 */
	public function testNotPromotedInProduction(): void {

		$eUser = $this->getUser();

		if($this->assertDecorPresent($eUser->notEmpty(), self::EMAIL.', compte du décor') === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($eUser);
		MainSetting::$forumOpen = fn(\user\User $eUser): bool => TRUE;
		MainSetting::$forumPromoted = FALSE;

		try {

			$this->assertEquals(\structure\StructureSetting::hasForumPackage(), ForumLib::isOpen($eUser), 'la communauté reste ouverte au compte');
			$this->assertFalse(ForumLib::isPromoted($eUser), 'sans s\'y promouvoir');

			[$data] = $this->execute($this->getData($eUser));

			$this->assertFalse($data->hasCommunityHome, 'l\'accueil reste celui sans communauté, espace client compris');
			$this->assertEquals(NULL, $data->communityHome, 'et ne lit rien de la communauté');

			// Contre-épreuve : promue, la même lecture la nomme.
			MainSetting::$forumPromoted = TRUE;

			$this->assertEquals(\structure\StructureSetting::hasForumPackage(), ForumLib::isPromoted($eUser), 'promue, elle se nomme au compte');

		} finally {
			MainSetting::$forumOpen = $this->forumOpenInitial;
			MainSetting::$forumPromoted = TRUE;
		}

	}

	public function testClosedInProduction(): void {

		$eUser = $this->getUser();

		if($this->assertDecorPresent($eUser->notEmpty(), self::EMAIL.', compte du décor') === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($eUser);
		// La réponse de production à ce compte, que forum/OpenProd éprouve sur un compte hors de l'équipe.
		MainSetting::$forumOpen = fn(\user\User $eUser): bool => FALSE;

		try {

			$this->assertFalse(ForumLib::isOpen($eUser), 'la communauté fermée au compte du décor');

			[$data, $template] = $this->execute($this->getData($eUser));

			$this->assertFalse($data->hasCommunityHome, 'l\'accueil reste celui sans communauté');
			$this->assertEquals(NULL, $data->communityHome, 'et ne lit rien de la communauté');
			$this->assertEquals(0, $data->cDateTraining->count(), 'les formations restent en cartes, sans rangs de dates');
			$this->assertTrue($template->mainContainer, 'la vue garde la colonne du gabarit, sans bande bord à bord');

		} finally {
			MainSetting::$forumOpen = $this->forumOpenInitial;
		}

	}

	public function testOpenToAuthorized(): void {

		$eUser = $this->getUser();

		if($this->assertDecorPresent($eUser->notEmpty(), self::EMAIL.', compte du décor') === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($eUser);
		// Le compte tient lieu d'un compte autorisé en production.
		MainSetting::$forumOpen = fn(\user\User $eUser): bool => TRUE;

		try {

			[$data, $template] = $this->execute($this->getData($eUser));

			if(\structure\StructureSetting::hasForumPackage() === FALSE) {
				$this->assertFalse($data->hasCommunityHome, 'sans le package forum, l\'accueil reste celui sans communauté');
				$this->assertEquals(NULL, $data->communityHome, 'et ne lit rien de la communauté');
				return;
			}

			$this->assertTrue($data->hasCommunityHome);
			$this->assertTrue(is_array($data->communityHome), 'l\'accueil prépare la partie communauté');
			$this->assertEquals(['cShowcase', 'cTopic', 'cTopicReplied', 'cTopicExchange', 'cBoardExchange', 'canShowcase', 'hasShowcase', 'canTopic'], array_keys($data->communityHome));

			if(FEATURE_TRAINING and $data->cCourseTraining->notEmpty()) {
				$this->assertTrue($data->cDateTraining->count() > 0 and $data->cDateTraining->count() <= TrainingLib::HOME_COURSES, 'les dates en rangs, '.TrainingLib::HOME_COURSES.' au plus');
			}

		} finally {
			MainSetting::$forumOpen = $this->forumOpenInitial;
		}

	}

	public function testCreateWithoutCommunity(): void {

		$eUser = $this->getUser(self::EMAIL_CREATE);

		if($this->assertDecorPresent($eUser->notEmpty(), self::EMAIL_CREATE.', compte du décor') === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($eUser);
		MainSetting::$forumOpen = fn(\user\User $eUser): bool => TRUE;

		try {

			[$data, $template] = $this->execute($this->getData($eUser));

			if($this->assertDecorPresent($data->isStructureCreate, self::EMAIL_CREATE.' producteur sans structure, sur le parcours de création') === FALSE) {
				return;
			}

			$this->assertEquals(\structure\StructureSetting::hasForumPackage(), $data->hasCommunityHome, 'la communauté ouverte au compte, si le package forum est installé');
			$this->assertEquals(NULL, $data->communityHome, 'le parcours de création ne lit rien de la communauté');
			$this->assertEquals($data->hasCommunityHome, $data->eStructureCreate['canJoinCommunity'], 'le parcours de création offre la communauté qui lui est ouverte');
			$this->assertTrue($template->mainContainer, 'la vue garde la colonne du gabarit, sans bande bord à bord');

			// Fermée au compte, comme en production à tout compte hors de l'équipe et des comptes nommés : aucun lien
			// vers une porte fermée.
			MainSetting::$forumOpen = fn(\user\User $eUser): bool => FALSE;

			[$data] = $this->execute($this->getData($eUser));

			$this->assertFalse($data->eStructureCreate['canJoinCommunity'], 'la communauté fermée au compte, le parcours de création ne l\'offre pas');

			// Ouverte mais sans promotion, comme en production avant l'ouverture de la Discussion : pas plus.
			MainSetting::$forumOpen = fn(\user\User $eUser): bool => TRUE;
			MainSetting::$forumPromoted = FALSE;

			[$data] = $this->execute($this->getData($eUser));

			$this->assertFalse($data->eStructureCreate['canJoinCommunity'], 'sans promotion, le parcours de création ne l\'offre pas');

		} finally {
			MainSetting::$forumOpen = $this->forumOpenInitial;
			MainSetting::$forumPromoted = TRUE;
		}

	}

	private function getUser(string $email = self::EMAIL): \user\User {

		return \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail($email)
			->get();

	}

	/** Ce que `PageLib` pose avant l'accueil d'un connecté, `hasCommunityHome` compris */
	private function getData(\user\User $eUser): \stdClass {

		$data = new \stdClass();
		$data->eUserOnline = $eUser;
		$data->isLogged = TRUE;
		$data->userDeletedAt = NULL;
		$data->ccStructureUser = \structure\StructureLib::getByUser($eUser, withFeature: TRUE, index: ['type', 'id']);
		$data->nStructureUser = $data->ccStructureUser->countByDepth();
		$data->hasCommunityHome = ForumLib::isPromoted($eUser);
		$data->eUserOnline['eUserAvatar'] = \user\UserAvatarLib::getByUser($data->eUserOnline);

		return $data;

	}

	/** La page exécutée, puis sa vue rendue sur ce qu'elle a préparé : ce que la vue a posé sur le gabarit */
	private function execute(\stdClass $data): array {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'index'), $data);
			throw new \Exception('l\'accueil n\'a levé aucune vue');
		} catch(\ViewAction $action) {
			// La vue que la page lève, rendue plus bas.
		} finally {
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

		require_once \Package::getFileFromUri('main/index', 'view');

		$view = \View::get('logged', $action);
		$template = new \ReflectionMethod(\View::class, 'getTemplate')->invoke($view);
		$template->setData($data);

		ob_start();
		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);
		ob_end_clean();

		return [$data, $template];

	}

}
?>
