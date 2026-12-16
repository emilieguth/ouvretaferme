<?php
namespace amap;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Le décor des tests du package, posé par les tests eux-mêmes.
 *
 * Aucune de ces fixtures n'existe en production : une base de dev rechargée depuis une copie de la
 * production les perd toutes. Le semis tourne donc dans init() et il est rejouable : ce qui existe
 * se garde, ce qui manque se crée. Un premier lancement sur une base neuve sème tout, les suivants
 * ne font que retrouver.
 *
 * ⚠️ Hors de toute transaction, et c'est forcé : `StructureLib::create()` émet un `CREATE DATABASE`,
 * qui valide implicitement la transaction ouverte, et `rollBack()` annule tout sans savepoint
 * (`framework/core/Module.php:1910`). Chaque méthode garde sa transaction, qui ne porte que ce
 * qu'elle écrit.
 *
 * Ce qui est semé, et pourquoi :
 * - l'AMAP « zzTest L'AMAP d'Été 🥬 », sous le nom que pose aussi `amap/configure/amapFixture` :
 *   le compte `USER` en est l'administrateur, c'est le seul compte réel dont le décor dépend ;
 * - une structure productrice témoin sous le même propriétaire : ce qu'une AMAP est seule à recevoir
 *   ne se prouve qu'en le cherchant aussi là où il ne doit pas être, et le menu ne se rend qu'à un
 *   membre, d'où le compte `USER` des deux côtés ;
 * - un producteur fictif, administrateur de deux structures productrices : le choix « Au nom de »
 *   ne se pose qu'à partir de deux ;
 * - un second compte fictif sans aucune structure, dont chaque test pose ce qu'il lui faut (rien,
 *   ou une adhésion sans administrer) dans sa propre transaction.
 *
 * Les comptes fictifs sont en `example.org`, domaine réservé où aucun envoi n'est délivré.
 */
abstract class AmapFixtureTest extends \Test {

	use \structure\StructureConnectionFixture;

	/** Administrateur de l'AMAP semée */
	const USER = 1;

	const EMAIL_PRODUCER = 'zztest.producteur@example.org';
	const EMAIL_EMPLOYEE = 'zztest.salarie@example.org';

	const NAME_AMAP = 'zzTest L\'AMAP d\'Été 🥬';
	const NAME_PRODUCER = 'zzTest ferme sans AMAP';
	const NAME_STRUCTURE_FIRST = 'zzTest Fournil du Chemin creux';
	const NAME_STRUCTURE_SECOND = 'zzTest GAEC des Trois Fours';

	/**
	 * Une AMAP où aucune méthode n'écrit hors de sa transaction, pour celles qui éprouvent un compte
	 * de toute l'AMAP (étapes de mise en route, dernier retiré) : ce compte ne se borne pas aux fiches
	 * que la méthode pose, et l'AMAP semée, partagée par tout le package, vit d'un lancement à l'autre.
	 */
	const NAME_AMAP_BLANK = 'zzTest AMAP sans adhérent';

	/** Ce qui nomme une invitation dans un avertissement ou un échec : ni son adresse ni sa clé, qui ouvre l'équipe. */
	const INVITE_NAMED = ['id', 'type', 'status', 'used', 'createdAt'];

	protected int $amap;
	protected int $producer;
	protected int $structureFirst;
	protected int $structureSecond;
	protected int $userProducer;
	protected int $userEmployee;

	/** Semée à la demande, par les seules classes qui l'emploient (`seedAmapBlank()`). */
	protected int $amapBlank;

	/** La raison du refus, quand le semis n'a pas pu aller au bout */
	private ?string $seedFailure = NULL;

	private \user\User $eUserInitial;

	/** Le serveur dont `setUp()` a ouvert la transaction */
	private string $server = '';

	/** Le plus grand id d'invitation de l'AMAP au moment où `setUp()` ouvre, `NULL` sans décor */
	private ?int $inviteMark = NULL;

	/** La méthode ferme elle-même la transaction (`leaveTransaction()`, `declareTransactionClosed()`) */
	private bool $transactionClosedByTest = FALSE;

	public function init(): void {

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		// ⚠️ Une exception qui sort de init() interrompt le fichier sans bilan, et ce qui compte les
		// échecs le prend alors pour non exécuté. Le refus se garde et chaque contrôle le rend en
		// échec nommé par assertFixtures().
		try {
			$this->seed();
		} catch(\Throwable $e) {
			$this->seedFailure = $e->getMessage().' ('.$e->getFile().':'.$e->getLine().')';
		}

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	public function finalize(): void {
		\user\ConnectionLib::setOnline($this->eUserInitial);
	}

	/**
	 * Chaque méthode tourne dans une transaction annulée par `tearDown()`.
	 *
	 * ⚠️ Un `rollBack()` du code éprouvé (un doublon refusé par `MemberLib::create()`) vide toute la
	 * pile, et une instruction DDL valide la transaction de la connexion : ce que la méthode écrit
	 * ensuite reste en base. `tearDown()` le dit, nommé, par le contrôle de `\dev\TransactionTest`, et
	 * retire les invitations que la méthode a laissées dans l'AMAP du décor, que `StartTest`,
	 * `DashboardTest` et `ProducerInviteFinishedTest` comptent.
	 *
	 * ⚠️ `tearDown()` ne retire que ce qu'il voit partir : un processus tué avant lui, ou une méthode
	 * sortie de sa transaction qui ne range pas, laisse son invitation aux lancements suivants. Chaque
	 * méthode part donc d'une AMAP sans invitation, retirées avant la transaction (`clearInvites()`).
	 */
	public function setUp(): void {

		$this->transactionClosedByTest = FALSE;

		// Sans décor, pas d'AMAP à vider ni à marquer, et `assertFixtures()` fait échouer la méthode.
		if($this->seedFailure === NULL) {

			$this->openAmap();

			foreach($this->clearInvites() as $invite) {
				\dev\TestLib::addWarning(static::class.'::'.$this->getTestMethod().'(), invitation '.self::describeInvite($invite).' trouvée sur l\'AMAP du décor '.$this->amap.' avant la méthode, retirée');
			}

		} else {
			$this->inviteMark = NULL;
		}

		$states = \ModuleModel::getTransactionStates();

		$this->getTransactionModel()->beginTransaction();

		$this->server = \dev\TransactionTest::getOpenedServer($states, \ModuleModel::getTransactionStates());

	}

	public function tearDown(): void {

		$refusals = ($this->server === '') ? [] : \dev\TransactionTest::getRefusals(\ModuleModel::getTransactionStates(), $this->server);

		$committed = FALSE;
		$implicitCommit = FALSE;

		foreach($refusals as [$server, $refusal]) {

			if($refusal === \dev\TransactionTest::CLOSED and $this->transactionClosedByTest) {
				continue;
			}

			$text = match($refusal) {
				\dev\TransactionTest::CLOSED => 'la transaction ouverte par setUp() est fermée, ce que la méthode a écrit ensuite reste en base',
				\dev\TransactionTest::NESTED => 'une transaction ouverte par la méthode est encore ouverte, tearDown() l\'annule avec le reste',
				\dev\TransactionTest::IMPLICIT_COMMIT => 'un commit implicite a validé ce que la méthode avait écrit avant lui',
				\dev\TransactionTest::FOREIGN => 'une transaction est ouverte sur un serveur que la classe n\'a pas ouvert',
			};

			\dev\TestLib::addWarning(static::class.'::'.$this->getTestMethod().'() sur '.$server.', '.$text);

			if($refusal === \dev\TransactionTest::CLOSED) {
				$committed = TRUE;
			} else if($refusal === \dev\TransactionTest::IMPLICIT_COMMIT) {
				$committed = TRUE;
				$implicitCommit = TRUE;
			}

		}

		if($implicitCommit) {

			// La pile est restée à 1 et la connexion n'a plus de transaction : `rollBack()` remet la pile
			// à zéro puis lève côté PDO. Sans cet appel, le setUp() suivant n'ouvrirait rien.
			try {
				$this->getTransactionModel()->rollBack();
			} catch(\PDOException) {
			}

		} else {
			$this->getTransactionModel()->rollBack();
		}

		if($committed and $this->inviteMark !== NULL) {
			$this->sweepInvites();
		}

		$this->server = '';

	}

	/**
	 * L'AMAP du décor ouverte, comme sa page l'ouvre avant d'en lire les lignes. Chaque méthode part de
	 * là, quelle que soit la structure qu'une page jouée par la précédente a laissée ouverte. Sans
	 * migration : une migration jouée par un décor serait une écriture que le test n'éprouve pas.
	 */
	protected function openAmap(): void {
		$this->openStructure($this->getStructure($this->amap));
	}

	/**
	 * Le modèle sur lequel la transaction de la méthode s'ouvre. La pile se compte par serveur et
	 * non par modèle (`ModuleModel::beginTransaction()`) : le choix nomme ce que la classe éprouve.
	 */
	protected function getTransactionModel(): \ModuleModel {
		return Distribution::model();
	}

	/**
	 * Sortir de la transaction ouverte par `setUp()`, pour une méthode qui écrit comme la production
	 * et range elle-même ce qu'elle a écrit. `tearDown()` ne la signale pas et ne balaie rien.
	 */
	protected function leaveTransaction(): void {

		$this->getTransactionModel()->commit();

		$this->declareTransactionClosed();

	}

	/**
	 * Pour une méthode dont le code éprouvé annule la transaction, parce que ce refus est ce qu'elle
	 * vérifie, et qui ne fait plus que lire ensuite. `tearDown()` ne la signale pas et ne balaie rien.
	 */
	protected function declareTransactionClosed(): void {
		$this->transactionClosedByTest = TRUE;
	}

	/**
	 * L'AMAP du décor sans invitation avant la méthode, puis la marque de `tearDown()`.
	 *
	 * Sans borne, ni par id ni par date : ce qui reste d'un lancement antérieur est sous toute marque
	 * prise maintenant, et `setClock()` fige l'heure de création, qu'un reste peut porter dans le futur.
	 * Rend chaque invitation retirée, par id, réduite à ce qui la nomme (`INVITE_NAMED`), et `setUp()`
	 * en fait un avertissement : une autre session qui joue le paquet au même moment sur la même base
	 * perd la sienne, et c'est par ce nom que son rouge s'attribue.
	 *
	 * Une invitation qui reste après le passage fait échouer la méthode, nommée elle aussi : les comptes
	 * de `StartTest`, `DashboardTest` et `ProducerInviteFinishedTest` rougiraient sinon sans la désigner.
	 */
	protected function clearInvites(): array {

		$this->inviteMark = 0;

		$swept = [];
		$refusals = [];

		foreach($this->sweepInvites() as $id => [$invite, $refusal]) {

			if($refusal === NULL) {
				$swept[$id] = $invite;
			} else {
				$refusals[$id] = $refusal;
			}

		}

		// Marque par id et non par date : `setClock()` fige l'heure, l'id ne fait qu'augmenter.
		$this->inviteMark = \structure\Invite::model()
			->whereStructure($this->amap)
			->getValue(new \Sql('COALESCE(MAX(id), 0)'));

		if($this->inviteMark === 0) {
			return $swept;
		}

		$cInvite = \structure\Invite::model()
			->select(\structure\Invite::getSelection())
			->whereStructure($this->amap)
			->getCollection();

		foreach($cInvite as $eInvite) {
			$this->assertFail('décor : l\'invitation '.self::describeInvite($eInvite->extracts(self::INVITE_NAMED)).' reste sur l\'AMAP '.$this->amap.' avant '.static::class.'::'.$this->getTestMethod().'(), retrait refusé : '.($refusals[$eInvite['id']] ?? 'relue après le balai'));
		}

		return $swept;

	}

	/**
	 * Retire les invitations de l'AMAP écrites pour de bon au-dessus de la marque, et rend pour chacune,
	 * par id, ce qui la nomme (`INVITE_NAMED`) et la raison d'un retrait refusé, `NULL` quand elle est partie.
	 *
	 * Le décor n'en laisse aucune par conception. Une autre session qui en écrirait une sur la même
	 * AMAP la perdrait aussi : en `tearDown()` la fenêtre est celle d'une méthode déjà en défaut, en
	 * `setUp()` elle est celle de toute la passe (`clearInvites()`). Un retrait refusé en `tearDown()`
	 * se dit au `setUp()` suivant, qui retrouve l'invitation.
	 */
	private function sweepInvites(): array {

		$cInvite = \structure\Invite::model()
			->select(\structure\Invite::getSelection())
			->whereStructure($this->amap)
			->whereId('>', $this->inviteMark)
			->getCollection();

		$outcomes = [];

		foreach($cInvite as $eInvite) {

			try {

				// Une suppression ne passe pas par `build()`, même par la page. Par le Lib et non par la page : le décor retire aussi ce qu'`acceptDelete()` refuse à l'écran, une invitation épuisée.
				\structure\InviteLib::delete($eInvite);

				$outcomes[$eInvite['id']] = [$eInvite->extracts(self::INVITE_NAMED), NULL];

			} catch(\Throwable $e) {

				// `InviteLib::delete()` ouvre sa transaction avant ce qui peut lever : laissée ouverte, elle emboiterait celle de la méthode.
				\structure\Invite::model()->rollBack();

				$outcomes[$eInvite['id']] = [$eInvite->extracts(self::INVITE_NAMED), $e->getMessage()];

			}

		}

		return $outcomes;

	}

	private static function describeInvite(array $invite): string {
		return $invite['id'].' ('.$invite['type'].', '.$invite['status'].', used '.$invite['used'].', créée le '.$invite['createdAt'].')';
	}

	protected function assertFixtures(): bool {

		if($this->seedFailure !== NULL) {
			$this->assertFail('semis du décor refusé : '.$this->seedFailure);
			return FALSE;
		}

		return TRUE;

	}

	protected function getStructure(int $id): \structure\Structure {

		return \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($id)
			->get();

	}

	protected function getUser(int $id): \user\User {
		return \user\UserLib::getById($id, \user\User::getSelection());
	}

	/**
	 * Un rattachement posé au nom de quelqu'un.
	 *
	 * `ProducerLib::create()` fait entrer la structure sur la boutique du collectif, et
	 * `shopShare.createdBy` n'est pas nullable : sans personne en ligne, la base refuse l'écriture.
	 * Le produit n'y arrive jamais, le geste venant toujours d'une invitation acceptée
	 * (`InviteLib::acceptMember()`), donc d'un utilisateur connecté.
	 *
	 * La connexion est rendue telle qu'elle était : ce que le test pèse ensuite est le membre qu'il
	 * a choisi, pas celui au nom de qui le décor s'est monté.
	 */
	protected function createProducer(Producer $eProducer, \user\User $eUser): void {
		$this->runAs($eUser, fn() => ProducerLib::create($eProducer));
	}

	/** Même raison que `createProducer()` : le retour repose la participation à la boutique. */
	protected function restoreProducer(Producer $eProducer, \user\User $eUser): void {
		$this->runAs($eUser, fn() => ProducerLib::restore($eProducer));
	}

	private function runAs(\user\User $eUser, \Closure $write): void {

		$eUserOnline = \user\ConnectionLib::getOnline();

		\user\ConnectionLib::setOnline($eUser);

		try {
			$write();
		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

	/**
	 * ⚠️ Le semis remplit des mémoïsations de processus (les adhésions du connecté, les rôles) que
	 * les tests liraient ensuite comme si elles venaient de la base. Aucune de ces classes n'offre
	 * de purge : chaque statique reprend sa valeur de départ.
	 */
	protected function forgetSeed(): void {

		// La structure ouverte n'est pas une mémoïsation du semis, et `Structure` la tient en statique : sans
		// elle, la base resterait sur une structure que plus rien ne dit ouverte.
		$eStructureConnected = \structure\Structure::hasConnected() ? \structure\Structure::getConnected() : NULL;

		foreach([\structure\Structure::class, \structure\ConfigurationLib::class, \structure\FeatureLib::class, \structure\MemberLib::class, ConfigurationLib::class, ProducerLib::class, ReferentLib::class] as $class) {
			self::forgetStatics($class);
		}

		if($eStructureConnected !== NULL) {
			\structure\Structure::setConnected($eStructureConnected);
		}

	}

	/** Chaque statique déclarée par la classe reprend sa valeur de départ. */
	private static function forgetStatics(string $class): void {

		foreach(new \ReflectionClass($class)->getProperties(\ReflectionProperty::IS_STATIC) as $property) {

			if($property->getDeclaringClass()->getName() === $class and $property->hasDefaultValue()) {
				$property->setValue(NULL, $property->getDefaultValue());
			}

		}

	}

	/**
	 * La boutique en ligne de l'AMAP allumée sans repasser par l'interrupteur, que `ConfigurationTest`
	 * éprouve : le décor la laisse éteinte, et le cas qui lit la boutique publique ou la fenêtre de
	 * commande qu'elle règle l'allume.
	 */
	protected function enableShop(\structure\Structure $eStructureAmap): void {

		$this->inStructure($eStructureAmap, function() use($eStructureAmap) {

			$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);

			if($eConfiguration->hasFeature('shop') === FALSE) {
				$eConfiguration['features'] = [...$eConfiguration['features'], 'shop'];
				ConfigurationLib::update($eConfiguration, ['features']);
			}

		});

		$this->forgetSeed();

	}

	/**
	 * La cotisation d'un décor : un tarif unique au montant donné, ou aucun tarif pour `NULL`. Le
	 * tarif s'écrit par le Lib, ce que la page Cotisation ferait après `buildIndex()`.
	 */
	protected function setMembershipPrice(\structure\Structure $eStructure, ?float $amount): \Collection {

		$cMembershipPrice = new \Collection();

		if($amount !== NULL) {

			// Sans `buildIndex()` : le décor pose un montant que le test choisit, et le nom est celui que
			// la reprise donne, dans les bornes de `MembershipPrice.name`.
			$cMembershipPrice->append(new MembershipPrice([
				'amap' => $eStructure,
				'name' => MembershipPriceUi::getNameDefault(),
				'amount' => $amount
			]));

		}

		MembershipPriceLib::synchronize($eStructure, $cMembershipPrice);

		$this->forgetSeed();

		return MembershipPriceLib::getByAmap($eStructure);

	}

	/**
	 * Une action de page jouée comme une requête ajax : méthode HTTP posée (POST par défaut, GET pour une
	 * lecture), entrée dans `$_POST` ou `$_GET` selon la méthode, puis `Page::execute()` sur les pages
	 * que le routeur résout pour cette adresse, ce qui charge le fichier de page et parcourt sa chaîne
	 * (`applyElement`, `validate`, `build()`, Lib). Forme reprise de `runRestore()` dans
	 * `Producer.t.php`. Rend la classe de l'action levée et, pour un refus, l'état qui n'a pas validé.
	 *
	 * ⚠️ Un refus (`NotAction`) ne porte pas sa raison dans `getMessage()` : le cadriciel la rend en HTML
	 * dans la propriété protégée `wrong`, lue ici par réflexion. La raison se compare au nom de l'état,
	 * sinon un refus par un autre état (droit, élément absent) passerait pour celui qu'on attend.
	 *
	 * @return array{0: class-string, 1: ?string}
	 */
	protected function executePage(string $path, array $input, string $method = 'POST'): array {
		return $this->describeAction($this->executePageAction($path, $input, $method));
	}

	private function describeAction(?\Action $action): array {

		if($action === NULL) {
			return ['aucune action', NULL];
		}

		if($action instanceof \NotAction) {
			$wrong = new \ReflectionProperty(\NotAction::class, 'wrong')->getValue($action) ?? '';
			return [get_class($action), preg_match('/can not validate ([a-zA-Z]+)/', $wrong, $match) ? $match[1] : $wrong];
		}

		if($action instanceof \FailAction) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
			return [\FailAction::class, is_string($fail) ? $fail : implode(', ', array_column($fail->format(), 0))];
		}

		return [get_class($action), NULL];

	}

	/**
	 * L'adresse où mène la route quand elle redirige, ou ce qu'en rend `executePage()` sinon : la page
	 * vers laquelle une porte renvoie se lit sans comparer la seule classe de l'action.
	 */
	protected function redirection(string $path, array $input, string $method = 'POST'): string|array {

		$action = $this->executePageAction($path, $input, $method);

		if($action instanceof \RedirectAction) {
			return new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action);
		}

		return $this->describeAction($action);

	}

	/**
	 * Ce que rend la route, en trois valeurs comparables d'un coup : la classe de l'action, puis
	 * l'adresse et le statut HTTP d'une redirection, ou le message d'un rechargement, ou ce que
	 * `executePage()` dit d'un refus. Le statut se lit sur l'action : `redirection()` ne rend que
	 * l'adresse, et un 301 se garde en cache chez le navigateur quand l'état qui l'a dicté change.
	 *
	 * @return array{0: string, 1: ?string, 2: ?string}
	 */
	protected function actionOutcome(string $path, array $input, string $method = 'POST'): array {

		$action = $this->executePageAction($path, $input, $method);

		if($action instanceof \RedirectAction) {
			return [
				\RedirectAction::class,
				new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action),
				new \ReflectionProperty(\RedirectAction::class, 'httpStatus')->getValue($action)
			];
		}

		if($action instanceof \ReloadAction) {
			return [\ReloadAction::class, new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action), NULL];
		}

		return [...$this->describeAction($action), NULL];

	}

	/**
	 * L'origine que pose une lecture pour son formulaire, le mode de requête posé comme le routeur le
	 * pose : `ajax` pour un panneau ouvert par-dessus un écran, `http` pour la page entière. Le mode se
	 * rend en `finally`, sans quoi la méthode suivante se croirait dans un panneau. `$read` lit
	 * l'origine sur ce que la page a préparé ; une lecture qui ne s'ouvre pas rend sa classe.
	 */
	protected function readOrigin(string $path, array $get, string $requestedWith, \Closure $read): ?string {

		$property = new \ReflectionProperty(\Route::class, 'requestedWith');
		$initial = $property->getValue();

		// Hors ligne de commande, `\main\PageLib::common()` relit dans la session ce que la connexion y
		// pose, comme `UserAvatarTest::executeAvatar()` le prépare.
		\session\SessionLib::set('userDeletedAt', NULL);
		$property->setValue(NULL, $requestedWith);

		try {
			$action = $this->executePageAction($path, $get, 'GET');
		} finally {
			$property->setValue(NULL, $initial);
		}

		if($action instanceof \ViewAction === FALSE) {
			return 'pas de vue : '.($action === NULL ? 'aucune action' : $action::class);
		}

		return $read(new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action));

	}

	/**
	 * La même requête que `executePage()`, qui rend l'action levée elle-même : un test y lit ce que la
	 * classe ne dit pas, comme le message de succès d'un `ReloadAction`. `$data` reçoit ce que la page
	 * pose, pour lire après une écriture ce qu'elle a laissé sur l'élément et qu'aucune redirection ne
	 * porte (`mailsNotified`).
	 */
	protected function executePageAction(string $path, array $input, string $method = 'POST', \stdClass $data = new \stdClass()): ?\Action {

		// HttpRoute pose LIME_URL, pas le lanceur de tests : ConnectionLib::checkLogged(), appelé par le
		// constructeur de `payment/method`, la lit en valeur par défaut d'argument
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		$_REQUEST = $input;

		if($method === 'GET') {
			$_GET = $input;
		} else {
			$_POST = $input;
		}

		try {
			// Ce que la route HTTP pose avant la page, et qu'une page de l'adhérent lit pour le retrouver.
			$data->eUserOnline = \user\ConnectionLib::getOnline();

			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), $data);
			return NULL;
		} catch(\Action $action) {
			return $action;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	/**
	 * Le corps d'une vue, rendu sur ce que sa page a préparé. Le gabarit n'est pas construit : il lit
	 * ce que la route HTTP pose avant la page (`isLogged`, `tip`…), que le lanceur de tests n'a pas.
	 * `$header` y ajoute la tête que la vue pose sur le gabarit, où vivent des gestes comme la roue de
	 * la fiche d'une souscription. Sous le bandeau de l'AMAP, cette tête est le titre de l'écran
	 * (`mainTitle`) : `$title` à `FALSE` la retire, pour juger le corps seul.
	 */
	protected function renderView(string $path, string $request, string $name, array $input = [], bool $header = FALSE, bool $title = TRUE): string {

		$action = $this->executePageAction($path, $input, 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		// `AmapAction::render()` pose les menus du connecté avant la vue, qui les lit pour le titre d'un
		// menu de plusieurs pages.
		if($action instanceof \AmapAction) {
			$data->amapMenus = \structure\MenuLib::getAmapGroupMenus($data->eStructure);
		}

		$view = $this->getView($request, $name);
		$template = $this->getTemplate($action, $view);
		$template->setData($data);

		ob_start();
		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);

		// Le titre principal est propre aux gabarits d'une structure : celui de la documentation n'en a pas.
		$mainTitle = ($title and property_exists($template, 'mainTitle')) ? $template->mainTitle : '';

		$body = ob_get_clean();

		return $mainTitle.($header ? $template->header : '').$body;

	}

	/**
	 * Le gabarit que l'action donnerait à la vue. Une vue partagée par une AMAP et une ferme est typée
	 * par l'interface `DynamicTemplate`, que `View::getTemplate()` ne sait pas instancier : c'est
	 * l'action qui choisit, `AmapAction` pour l'AMAP et `DynamicAction` selon le type de la structure.
	 */
	protected function getTemplate(\ViewAction $action, \View $view): \Template {

		if($action instanceof \AmapAction) {
			return new \AmapTemplate();
		}

		if($action instanceof \DynamicAction) {

			$eStructure = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eStructure;

			if($eStructure->isAmap()) {
				return new \AmapTemplate();
			} else if($eStructure->isCommunity()) {
				return \NetworkTemplate::serves($eStructure) ? new \NetworkTemplate() : new \CommunityTemplate();
			} else {
				return new \StructureTemplate();
			}

		}

		return new \ReflectionMethod(\View::class, 'getTemplate')->invoke($view);

	}

	/**
	 * La page entière, gabarit compris, rendue comme le cadriciel la servirait au compte connecté, sur
	 * le modèle de `renderRoute()` dans `learning/test/LearningFixture.t.php`. C'est le gabarit qui
	 * refuse une AMAP (`StructureTemplate::build()`), donc une vue ne s'éprouve qu'ainsi : `renderView()`
	 * ne le construit pas. Rend la classe de l'action levée à la place d'une vue, `$path` étant une
	 * adresse ou un nom de page, avec ses paramètres en chaîne de requête. `$data` rend ce que la page
	 * et l'action ont posé pour le gabarit, comme les menus du connecté (`AmapAction`).
	 *
	 * `$template` rend, à qui le demande, le gabarit tel que la vue l'a rempli. L'action construit le
	 * sien sans le rendre (`AmapAction::render()`) : la vue se rejoue sur un gabarit neuf, celui que
	 * l'action aurait choisi (`getTemplate()`), avec les mêmes données.
	 */
	protected function renderRoute(string $path, ?\stdClass &$data = NULL, ?\Template &$template = NULL): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$get = [];
		parse_str(parse_url($path, PHP_URL_QUERY) ?? '', $get);
		$path = ltrim(parse_url($path, PHP_URL_PATH), '/');

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$get, [], $get];

		// Ce que `main\PageLib::common()` pose avant la page pour la navigation du compte connecté.
		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();
		$data->isLogged = $data->eUserOnline->notEmpty();
		$data->userDeletedAt = NULL;
		$data->ccStructureUser = \structure\StructureLib::getOnline();
		$data->nStructureUser = $data->ccStructureUser->countByDepth();
		$data->hasLearning = \learning\CourseLib::isOpenByStructures($data->ccStructureUser);
		$data->hasCommunityHome = FALSE;
		$data->notificationsUnseen = $data->isLogged ? \structure\MemberLib::getUnseenByStructure() : [];
		$data->tos = NULL;
		$data->logInExternal = NULL;
		$data->browserObsolete = FALSE;
		$data->tip = NULL;

		$action = NULL;

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), $data);
		} catch(\ViewAction $viewAction) {
			$action = $viewAction;
		} catch(\Action $other) {
			return get_class($other);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

		if($action === NULL) {
			throw new \Exception($path.' ne lève pas de vue');
		}

		// La vue se lit par `getView()` et se pose sur l'action : `run()` chargerait son fichier dans le
		// registre global, où deux fichiers de vues déclarent souvent le même nom (`update`), et une
		// passe qui ouvre des pages de plusieurs packages lèverait sur le second.
		$view = $this->getView(...$this->getViewName($action));
		new \ReflectionProperty(\ViewAction::class, 'view')->setValue($action, $view);

		$level = ob_get_level();
		ob_start();

		try {
			$action->run();
		} catch(\Action $other) {
			return get_class($other);
		} finally {

			$rendered = '';

			while(ob_get_level() > $level) {
				$rendered = ob_get_clean().$rendered;
			}

		}

		// Trois arguments : l'appelant attend le gabarit.
		if(func_num_args() === 3) {

			$dataAction = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

			$template = $this->getTemplate($action, $view);
			$template->setData($dataAction);

			ob_start();

			try {
				new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $dataAction, $template);
			} finally {
				ob_end_clean();
			}

		}

		return $rendered;

	}

	/**
	 * La requête et le nom de la vue qu'une action désigne, lus comme `ViewAction::run()` les lit.
	 *
	 * @return array{0: string, 1: string}
	 */
	private function getViewName(\ViewAction $action): array {

		$path = new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action);

		if($path === NULL) {
			return [\Page::getRequest(), \Page::getName()];
		}

		if(str_starts_with($path, ':')) {
			return [\Page::getRequest(), substr($path, 1)];
		}

		if(str_contains($path, ':')) {
			return explode(':', $path, 2);
		}

		return [$path, 'index'];

	}

	/**
	 * À appeler depuis `init()`, hors de toute transaction comme le reste du semis : seules les classes
	 * qui l'emploient paient le `CREATE DATABASE` d'une base neuve. Un refus se rend par
	 * `assertFixtures()`, comme celui du semis.
	 */
	protected function seedAmapBlank(): void {

		try {
			$this->amapBlank = $this->seedStructure(\structure\Structure::AMAP, self::NAME_AMAP_BLANK, $this->getUser(self::USER))['id'];
		} catch(\Throwable $e) {
			$this->seedFailure ??= $e->getMessage().' ('.$e->getFile().':'.$e->getLine().')';
		}

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	private function seed(): void {

		$eUser = $this->getUser(self::USER);

		if($eUser->empty()) {
			throw new \Exception('utilisateur '.self::USER.' introuvable dans la copie de production');
		}

		$eUserProducer = $this->seedUser(self::EMAIL_PRODUCER, 'Producteur');
		$eUserEmployee = $this->seedUser(self::EMAIL_EMPLOYEE, 'Salarié');

		$eStructureAmap = $this->seedStructure(\structure\Structure::AMAP, self::NAME_AMAP, $eUser);
		$eStructureProducer = $this->seedStructure(\structure\Structure::PRODUCER, self::NAME_PRODUCER, $eUser);
		$eStructureFirst = $this->seedStructure(\structure\Structure::PRODUCER, self::NAME_STRUCTURE_FIRST, $eUserProducer);
		$eStructureSecond = $this->seedStructure(\structure\Structure::PRODUCER, self::NAME_STRUCTURE_SECOND, $eUserProducer);

		$this->seedLegal($eStructureProducer);
		$this->seedLegal($eStructureFirst);
		$this->seedLegal($eStructureSecond);

		$this->amap = $eStructureAmap['id'];
		$this->producer = $eStructureProducer['id'];
		$this->structureFirst = $eStructureFirst['id'];
		$this->structureSecond = $eStructureSecond['id'];
		$this->userProducer = $eUserProducer['id'];
		$this->userEmployee = $eUserEmployee['id'];

	}

	/** Retrouvé par son adresse, que l'unicité de `user.email` rend sûre. */
	protected function seedUser(string $email, string $lastName): \user\User {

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

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création du compte '.$email.' refusée : '.json_encode($fw->get())));

		return $this->getUser($eUser['id']);

	}

	/**
	 * Retrouvée par son nom : son identifiant change à chaque base neuve. Créée par le chemin de
	 * `/demarrer/*`, `build()` puis `StructureLib::create()`, qui fait du propriétaire son
	 * administrateur.
	 */
	protected function seedStructure(string $type, string $name, \user\User $eUserOwner): \structure\Structure {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereName($name)
			->get();

		if($eStructure->notEmpty()) {
			return $eStructure;
		}

		\user\ConnectionLib::setOnline($eUserOwner);

		$eStructure = new \structure\Structure(['type' => $type, 'owner' => $eUserOwner]);

		$input = [
			'name' => $name,
			'isLegal' => 0,
			'legalEmail' => 'zztest+'.uniqid().'@example.org',
			// L'identifiant du pays et non son code : la colonne est un `?user\Country`.
			'legalCountry' => 75,
			'startedAt' => date('Y'),
			'organic' => \structure\Structure::NO,
			'qualities' => [],
		];

		if($type === \structure\Structure::PRODUCER) {
			$input['producerType'] = \structure\Structure::REAL;
		}

		$fw = new \FailWatch();

		$eStructure->build(\structure\StructureLib::getPropertiesCreate()($eStructure), $input, new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création de « '.$name.' » refusée : '.json_encode($fw->get())));

		\structure\StructureLib::create($eStructure);

		return $this->getStructure($eStructure['id']);

	}

	/**
	 * Les informations légales d'une structure qui entre dans l'AMAP, sans lesquelles `ProducerLib::create()`
	 * et `restore()` la refusent. Posées seulement quand elles manquent, comme `writeLegal()` du décor
	 * vieilli. Un test qui fait entrer une structure de la base l'appelle dans sa transaction, qui les défait.
	 */
	protected function seedLegal(\structure\Structure $eStructure): void {

		if($eStructure->getLegalMissing() === []) {
			return;
		}

		// Sans `build()` : l'écran des données légales (`doUpdateLegal`) vérifierait aussi le pays d'une
		// structure qui ne l'a pas confirmé, et `StructureCountryTest` attend la structure témoin du décor
		// telle que sa création la laisse.
		\structure\Structure::model()->update($eStructure, [
			'legalName' => $eStructure['name'],
			'legalStreet1' => '1 chemin du Coteau',
			'legalPostcode' => '32000',
			'legalCity' => 'Auch',
			'legalCategory' => 6598,
			'legalCountry' => 75,
			'siret' => '00000009900015'
		]);

	}

	/**
	 * Une invitation par lien dans l'équipe de la structure, au rôle `$fqn`, qui a déjà servi `$used`
	 * fois sur `$limit`.
	 */
	protected function seedInviteLink(\structure\Structure $eStructure, string $fqn, ?int $limit = NULL, int $used = 0): void {

		$eInvite = new \structure\Invite([
			'structure' => $eStructure,
			'type' => \structure\Invite::MEMBER,
			'memberRole' => \structure\RoleLib::getOne($eStructure, $fqn),
			'email' => NULL,
			'limit' => $limit,
			'notifyEmail' => FALSE
		]);

		// Sans `build()`, dont `memberSection.check` attend la liste des sous-groupes que seul l'écran prépare : le décor ne pose qu'un rôle et une limite, que les comptes lisent.
		\structure\InviteLib::create($eInvite);

		// Les utilisations ne se saisissent pas : chaque arrivée par le lien les compte. Le décor les pose comme si le lien avait servi.
		$eInvite['used'] = $used;
		\structure\InviteLib::update($eInvite, ['used']);

	}

	/**
	 * Une course sur un verrou. Un processus PHP à part joue `$holding`, qui prend le verrou, le garde
	 * trois secondes puis défait sa transaction ; le test joue `$waiting` dès que ce processus a écrit
	 * LOCKED, et non après une attente fixe qu'un démarrage lent suffirait à dépasser.
	 *
	 * Le geste attendu se joue dans le processus du test, et non dans un second processus : la
	 * transaction de chaque méthode (`DistributionFixtureTest::setUp()`) rend son décor invisible à tout
	 * autre processus, et elle défait ce que le geste écrit. Le verrou tenu à part ne porte donc que sur
	 * une ligne que le semis a écrite hors de cette transaction, comme l'AMAP semée (`lockAmap()`).
	 *
	 * Les instants se comparent d'un processus à l'autre, et non à une durée d'attente qu'une machine
	 * chargée suffirait à mordre : le geste doit finir après la libération, et le témoin vérifie qu'il a
	 * commencé avant, sans quoi la course n'a pas eu lieu. Le code passe par l'environnement, la
	 * commande n'est faite que de littéraux, ce que `ShellCommandSentinel` exige de tout `proc_open()`.
	 */
	protected function assertWaitsForTheLock(string $holding, \Closure $waiting, string $message): void {

		$processA = $this->spawnRace(
			'\\amap\\Distribution::model()->beginTransaction();'
			.$holding
			.'echo "LOCKED\\n";'
			.'sleep(3);'
			.'echo "RELEASED:", microtime(TRUE), "\\n";'
			.'\\amap\\Distribution::model()->rollBack();'
		);

		// Un verrou que la transaction du test tiendrait déjà bloquerait le processus à part, qui
		// n'écrirait jamais LOCKED : la lecture s'arrête au bout de dix secondes au lieu d'attendre.
		$read = [$processA[1][1]];
		$write = $except = NULL;

		$locked = (stream_select($read, $write, $except, 10) === 1) ? fgets($processA[1][1]) : '';

		if($locked !== "LOCKED\n") {
			proc_terminate($processA[0]);
			$this->assertTrue(FALSE, $message.', le processus à part ne prend pas le verrou : '.$locked.$this->finishRace($processA));
			return;
		}

		$start = microtime(TRUE);
		$waiting();
		$done = microtime(TRUE);

		$outputA = $locked.$this->finishRace($processA);

		if(preg_match('/RELEASED:([0-9.]+)/', $outputA, $match) === 0) {
			$this->assertTrue(FALSE, $message.', le processus à part n\'a pas fini : '.$outputA);
			return;
		}

		$released = (float)$match[1];

		$this->assertTrue($start < $released, $message.', témoin : le geste part après la libération, la course n\'a pas eu lieu');
		$this->assertTrue($done >= $released, $message);

	}

	private function spawnRace(string $code): array {

		$process = proc_open(
			['php', 'framework/lime.php', '-e', 'dev', '-r', 'eval(getenv(\'AMAP_RACE\'));'],
			[1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
			$pipes,
			LIME_DIRECTORY,
			['AMAP_RACE' => $code] + getenv()
		);

		return [$process, $pipes];

	}

	private function finishRace(array $spawned): string {

		[$process, $pipes] = $spawned;

		$output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);

		fclose($pipes[1]);
		fclose($pipes[2]);
		proc_close($process);

		return $output;

	}

}
?>
