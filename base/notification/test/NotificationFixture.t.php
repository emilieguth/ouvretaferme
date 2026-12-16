<?php
namespace notification;

/**
 * Le décor que partagent les tests des notifications : une structure semée par le fichier lui-même,
 * avec sa base, et trois membres fictifs.
 *
 * « zzTest notifications tests », administrée par un utilisateur fictif, porte deux autres membres,
 * l'un sur le rôle permanent (droit `selling`), l'autre sur le rôle temporaire (sans). Tout se
 * retrouve par nom ou par adresse, et se rejoue sans rien recréer. Les adresses sont sur un domaine
 * réservé : aucun envoi du produit ne part chez quelqu'un.
 *
 * ⚠️ Cette structure n'est pas la 999885 « zzTest notifications », qui sert aux recettes : les deux
 * noms ne diffèrent que par le dernier mot. Chaque méthode d'ici vide la table des notifications du
 * décor, donc partager la structure effacerait ce qu'une recette est en train de regarder, sans que
 * personne ne sache d'où vient le trou. Une structure par usage, et chacun garde le sien.
 *
 * ⚠️ Pas de transaction : la structure se crée avec sa base (`CREATE DATABASE` valide implicitement
 * toute transaction ouverte), et les notifications vivent dans cette base, que la transaction de la
 * base commune ne couvrirait pas. Chaque méthode repart donc d'un décor vidé par setUp().
 *
 * ⚠️ La structure porte `hasShops`, et le semis le pose : une structure qui reçoit la notification
 * d'une commande a nécessairement des boutiques, et un décor qui décrit un état que la production
 * ne produit pas fait passer les tests par des chemins que personne n'emprunte. `StructureLib::create()`
 * laisse la fonctionnalité au défaut du schéma, qui est faux pour cet usage.
 *
 * Le décor porte aussi un groupe de formation, « zzTest notifications groupe », pour les types qu'un
 * groupe réserve par un rôle nommé (`right` à `fqn`, les formations) : le même administrateur le
 * possède, le membre permanent y est formateur, le temporaire stagiaire. Un groupe et non une
 * seconde ferme, parce que c'est le type de groupe qui borne ces types (`communityTypes`), et que
 * la ferme ne le porte pas.
 *
 * Cette classe est abstraite : l'exécuteur des tests la saute (`dev\TestLib::run()`).
 */
abstract class NotificationFixtureTest extends \Test {

	const NAME_STRUCTURE = 'zzTest notifications tests';
	const NAME_COMMUNITY = 'zzTest notifications groupe';

	const EMAIL_ADMIN = 'zztest.notification.tests@example.org';
	const EMAIL_PERMANENT = 'zztest.notification.tests.permanent@example.org';
	const EMAIL_TEMPORARY = 'zztest.notification.tests.temporaire@example.org';

	protected \structure\Structure $eStructure;
	protected \structure\Structure $eStructureCommunity;
	protected \user\User $eUserAdmin;
	protected \user\User $eUserPermanent;
	protected \user\User $eUserTemporary;

	protected \Closure $enabledInitial;
	protected \Closure $pilotageInitial;
	protected \Closure $resolveInitial;

	/** La raison du refus, quand le semis n'a pas pu aller au bout */
	protected ?string $seedFailure = NULL;

	public function init(): void {

		$this->enabledInitial = NotificationSetting::$enabled;
		$this->pilotageInitial = NotificationSetting::$pilotage;
		$this->resolveInitial = NotificationSetting::$resolve;

		// ⚠️ Une exception qui sort de init() interrompt le fichier sans bilan : le refus se garde,
		// et chaque cas le rend en échec nommé (assertFixtures()).
		try {
			$this->seed();
		} catch(\Throwable $e) {
			$this->seedFailure = $e->getMessage().' ('.$e->getFile().':'.$e->getLine().')';
		}

	}

	public function setUp(): void {

		NotificationSetting::$enabled = fn(\structure\Structure $eStructure): bool => TRUE;

		// La structure du décor ne souscrit aucune offre : la porte de l'offre Pilotage s'ouvre comme le drapeau,
		// et un cas qui parle du côté fermé la referme lui-même.
		NotificationSetting::$pilotage = fn(\structure\Structure $eStructure): bool => TRUE;

		if($this->seedFailure !== NULL) {
			return;
		}

		$this->clean();

	}

	/**
	 * Le décor ne survit pas au fichier : la structure porte aussi le décor de recette du lot 1, et
	 * une notification laissée derrière soi s'y ajouterait sans que personne ne sache d'où elle vient.
	 * Le script de recette la redépose sur ses propres commandes, à partir d'une table vide.
	 */
	public function finalize(): void {

		NotificationSetting::$enabled = $this->enabledInitial;
		NotificationSetting::$pilotage = $this->pilotageInitial;
		NotificationSetting::$resolve = $this->resolveInitial;

		if($this->seedFailure !== NULL) {
			return;
		}

		$this->clean();

	}

	/**
	 * Remise à zéro du décor, hors Lib : aucune règle du module ne gouverne la purge d'une fixture,
	 * et le compteur doit repartir de zéro quelle que soit la méthode précédente. Tous les membres et
	 * non les seuls comptes du décor : un compte rattaché à la structure pour une recette reçoit aussi
	 * les commandes émises ici, et sa notification restante suffirait au dédoublonnage pour taire
	 * toutes les émissions suivantes.
	 */
	private function clean(): void {

		$this->cleanStructure($this->eStructure);
		$this->cleanStructure($this->eStructureCommunity);

	}

	/**
	 * Les notifications vivent dans la base de la structure : la lecture et la purge s'y branchent
	 * par `NotificationLib::on()`, comme le traitement de la file.
	 */
	private function cleanStructure(\structure\Structure $eStructure): void {

		$cMember = \structure\Member::model()
			->select('user')
			->whereStructure($eStructure)
			->getCollection();

		NotificationLib::on($eStructure, fn() => Notification::model()
			->whereUser('IN', $cMember->getColumnCollection('user'))
			->delete());

		\communication\NoteRecipient::model()
			->whereStructure($eStructure)
			->delete();

		\structure\Member::model()
			->whereStructure($eStructure)
			->update([
				'notificationsUnseen' => 0,
				'notifications' => []
			]);

		// Une tâche qu'un cas aurait laissée derrière lui serait traitée par le passage du runner du
		// cas suivant, qui compterait une notification qu'il n'a pas émise.
		$cTask = \queue\Task::model()
			->select(['id'])
			->whereReference($eStructure['id'])
			->getCollection();

		foreach($cTask as $eTask) {
			\queue\TaskLib::delete($eTask);
		}

	}

	/**
	 * Le geste entier : la mise en file, puis le passage du runner qui la traite.
	 *
	 * Les deux sont ici parce que les cas qui suivent parlent de ce que le membre reçoit, pas de la
	 * file : sans le passage du runner, ils seraient tous verts sans qu'aucune notification n'ait été
	 * écrite. Le descripteur du produit relit la vente en base commune, que le décor n'a pas : il est
	 * remplacé pour la durée du fichier, comme `NotificationSetting::$enabled` l'est déjà.
	 */
	protected function emitSale(int $reference, int $group, ?float $amount = 10.0, string $shop = 'zzTest boutique', string $saleType = \selling\Sale::PRIVATE): void {

		$this->describe(fn(\structure\Structure $eStructure, ?int $referenceDescribed) => new Notification([
			'group' => $group,
			'content' => [
				'customer' => 'zzTest client '.$referenceDescribed,
				'shop' => $shop,
				'deliveryDate' => \Clock::date(),
				'amount' => $amount,
				'saleType' => $saleType
			]
		]));

		NotificationLib::emit($this->eStructure, \shop\NotificationLib::SALE, $reference);

		\queue\QueueLib::run(NotificationLib::getAction(\shop\NotificationLib::SALE));

	}

	/**
	 * Le même geste sur le groupe de formation, pour un type que le package `learning` émet : l'avis
	 * d'un stagiaire, dont le descripteur relit un avis que le décor n'écrit pas.
	 */
	protected function emitLearning(string $type, int $reference): void {

		$this->describeLearning(fn(\structure\Structure $eStructure, ?int $referenceDescribed) => new Notification([
			'group' => NULL,
			'content' => [
				'author' => 'zzTest S. '.$referenceDescribed,
				'rating' => 4,
				'course' => 'zzTest formation',
				'courseId' => 1
			]
		]));

		NotificationLib::emit($this->eStructureCommunity, $type, $reference);

		\queue\QueueLib::run(NotificationLib::getAction($type));

	}

	/**
	 * Substitue la relecture de l'objet, et elle seule : le type reste celui du produit, seul son
	 * `describe()` répond au test.
	 */
	protected function describe(\Closure $describe): void {

		NotificationDoubleLib::$describe = $describe;

		$this->resolveDoubles();

	}

	protected function describeLearning(\Closure $describe): void {

		NotificationDoubleLearningLib::$describe = $describe;

		$this->resolveDoubles();

	}

	/**
	 * Chaque package émetteur a son double, résolu comme le produit résout la classe réelle : par le
	 * segment du type qui précède le premier tiret.
	 */
	private function resolveDoubles(): void {

		NotificationSetting::$resolve = fn(string $type): string => match(NotificationSetting::getPackage($type)) {
			'learning' => NotificationDoubleLearningLib::class,
			default => NotificationDoubleLib::class
		};

	}

	/**
	 * Dans la base de la structure du décor, la ferme par défaut : c'est là que le traitement de la
	 * file écrit (`NotificationLib::on()`).
	 */
	protected function countNotifications(\user\User $eUser, \structure\Structure $eStructure = new \structure\Structure()): int {

		if($eStructure->empty()) {
			$eStructure = $this->eStructure;
		}

		return NotificationLib::on($eStructure, fn() => Notification::model()
			->whereUser($eUser)
			->count());

	}

	protected function getMemberOf(\user\User $eUser, \structure\Structure $eStructure): \structure\Member {

		return \structure\Member::model()
			->select(\structure\Member::getSelection())
			->whereUser($eUser)
			->whereStructure($eStructure)
			->get();

	}

	protected function getUnseen(\user\User $eUser, \structure\Structure $eStructure = new \structure\Structure()): int {

		if($eStructure->empty()) {
			$eStructure = $this->eStructure;
		}

		return \structure\Member::model()
			->select(['notificationsUnseen'])
			->whereStructure($eStructure)
			->whereUser($eUser)
			->get()['notificationsUnseen'];

	}

	protected function assertFixtures(): bool {

		if($this->seedFailure !== NULL) {
			$this->assertFail('semis du décor refusé : '.$this->seedFailure);
			return FALSE;
		}

		return TRUE;

	}

	protected function seed(): void {

		$this->eUserAdmin = $this->seedUser(self::EMAIL_ADMIN, 'Notification');
		$this->eUserPermanent = $this->seedUser(self::EMAIL_PERMANENT, 'Permanent');
		$this->eUserTemporary = $this->seedUser(self::EMAIL_TEMPORARY, 'Temporaire');

		$this->eStructure = $this->seedStructure($this->eUserAdmin);

		\structure\FeatureLib::updateFeature($this->eStructure, 'hasShops', TRUE);

		$cRole = \structure\RoleLib::getByStructure($this->eStructure, FALSE);

		$eRolePermanent = $cRole->find(fn(\structure\Role $e) => $e['selling'] === TRUE and $e['planning'] === \structure\Role::FULL)->first();
		$eRoleTemporary = $cRole->find(fn(\structure\Role $e) => $e['selling'] === FALSE and $e['planning'] === \structure\Role::LIMITED)->first();

		if($eRolePermanent === NULL or $eRoleTemporary === NULL) {
			throw new \Exception('rôles par défaut introuvables sur la structure '.$this->eStructure['id']);
		}

		$this->seedMember($this->eStructure, $this->eUserPermanent, $eRolePermanent);
		$this->seedMember($this->eStructure, $this->eUserTemporary, $eRoleTemporary);

		$this->eStructureCommunity = $this->seedCommunity($this->eUserAdmin);

		// Les rôles d'un groupe de formation sont nommés (`Role.fqn`), et c'est ce nom que les types
		// des formations réservent : le formateur, administrateur du groupe, est de l'équipe, le stagiaire non.
		$this->seedMember($this->eStructureCommunity, $this->eUserPermanent, \structure\RoleLib::getOne($this->eStructureCommunity, 'admin'));
		$this->seedMember($this->eStructureCommunity, $this->eUserTemporary, \structure\RoleLib::getOne($this->eStructureCommunity, 'student'));

		// Crée la table des notifications dans la base de chaque structure (do115). La ferme en
		// dernier : c'est sur sa base que le package reste branché pour les lectures directes du test.
		\structure\StructureLib::connectDatabase($this->eStructureCommunity);
		\structure\StructureLib::connectDatabase($this->eStructure);

	}

	/** Retrouvé par son adresse, que la contrainte d'unicité de `user.email` rend sûre. */
	private function seedUser(string $email, string $lastName): \user\User {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail($email)
			->get();

		if($eUser->notEmpty()) {
			return $eUser;
		}

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => $lastName,
			'email' => $email,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		\user\UserLib::create($eUser);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création de '.$email.' refusée : '.json_encode($fw->get())));

		return \user\UserLib::getById($eUser['id'], \user\User::getSelection());

	}

	/** Retrouvée par son nom : son identifiant change à chaque base neuve. */
	private function seedStructure(\user\User $eUserOwner): \structure\Structure {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereName(self::NAME_STRUCTURE)
			->get();

		if($eStructure->notEmpty()) {
			return $eStructure;
		}

		$eStructure = new \structure\Structure(['type' => \structure\Structure::PRODUCER, 'owner' => $eUserOwner]);

		$fw = new \FailWatch();

		$eStructure->build(\structure\StructureLib::getPropertiesCreate()($eStructure), [
			'name' => self::NAME_STRUCTURE,
			'isLegal' => 0,
			'legalEmail' => 'zztest+'.uniqid().'@example.org',
			// L'identifiant du pays et non son code : la colonne est un `?user\Country`.
			'legalCountry' => 75,
			'startedAt' => date('Y'),
			'organic' => \structure\Structure::NO,
			'qualities' => [],
			'producerType' => \structure\Structure::REAL
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création de « '.self::NAME_STRUCTURE.' » refusée : '.json_encode($fw->get())));

		\structure\StructureLib::create($eStructure);

		return \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($eStructure['id'])
			->get();

	}

	/**
	 * Retrouvé par son nom, comme la ferme. Le groupe se construit sous la connexion de son
	 * propriétaire, que le chemin de création d'un groupe suppose, puis la connexion d'avant est
	 * rendue.
	 */
	private function seedCommunity(\user\User $eUserOwner): \structure\Structure {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereName(self::NAME_COMMUNITY)
			->get();

		if($eStructure->notEmpty()) {
			return $eStructure;
		}

		$eUserInitial = \user\ConnectionLib::getOnline();

		try {

			\user\ConnectionLib::setOnline($eUserOwner);

			$eStructure = new \structure\Structure(['type' => \structure\Structure::COMMUNITY, 'owner' => $eUserOwner]);

			$fw = new \FailWatch();

			$eStructure->build(\structure\StructureLib::getPropertiesCreate()($eStructure), [
				'name' => self::NAME_COMMUNITY,
				'isLegal' => 0,
				'legalEmail' => 'zztest+'.uniqid().'@example.org',
				'legalCountry' => 75,
				'startedAt' => date('Y'),
				'organic' => \structure\Structure::NO,
				'qualities' => [],
				'communityType' => \structure\Structure::EDUCATION
			], new \PropertyList('create'));

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création de « '.self::NAME_COMMUNITY.' » refusée : '.json_encode($fw->get())));

			\structure\StructureLib::create($eStructure);

		} finally {
			\user\ConnectionLib::setOnline($eUserInitial);
		}

		return \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($eStructure['id'])
			->get();

	}

	private function seedMember(\structure\Structure $eStructure, \user\User $eUser, \structure\Role $eRole): void {

		$eMember = $this->getMemberOf($eUser, $eStructure);

		if($eMember->empty()) {

			$fw = new \FailWatch();

			\structure\MemberLib::create(new \structure\Member([
				'user' => $eUser,
				'structure' => $eStructure,
				'role' => $eRole,
				'status' => \structure\Member::IN
			]));

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('adhésion de '.$eUser['email'].' refusée : '.json_encode($fw->get())));

			return;

		}

		if($eMember['status'] !== \structure\Member::IN or $eMember['role']->is($eRole) === FALSE) {

			$eMember['status'] = \structure\Member::IN;
			$eMember['role'] = $eRole;

			\structure\MemberLib::update($eMember, ['status', 'role']);

		}

	}


}

/**
 * Le `NotificationLib` du produit, dont la seule relecture de l'objet est substituée.
 *
 * `describe()` va chercher la vente dans la base commune, que le décor n'a pas : c'est la seule
 * chose qu'un test ne peut pas jouer telle quelle. Tout le reste de ce que le package sait du type
 * — son droit, sa fonctionnalité, sa famille, le montant d'une occurrence, où mène un clic — reste
 * celui du produit, d'où l'héritage plutôt qu'une classe écrite de zéro : un double qui
 * redéclarerait tout divergerait sans que rien ne le dise.
 */
class NotificationDoubleLib extends \shop\NotificationLib {

	public static \Closure $describe;

	public static function describe(string $type, \structure\Structure $eStructure, ?int $reference): Notification {
		return (self::$describe)($eStructure, $reference);
	}

}

/**
 * Le pendant pour le package `learning`, dont `describe()` relit un message ou une inscription de la
 * base commune, que le décor n'écrit pas non plus.
 */
class NotificationDoubleLearningLib extends \learning\NotificationLib {

	public static \Closure $describe;

	public static function describe(string $type, \structure\Structure $eStructure, ?int $reference): Notification {
		return (self::$describe)($eStructure, $reference);
	}

}
?>
