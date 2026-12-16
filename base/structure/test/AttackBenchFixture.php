<?php
namespace structure;

require_once __DIR__.'/PageReplayFixture.php';

/**
 * Le banc d'attaque d'un paquet (chantier open-source, lot 15b) : chaque route d'écriture qui désigne un élément est
 * rejouée contre un élément d'une autre structure, et doit le refuser sans y toucher. Chaque paquet a son banc,
 * `<paquet>/test/AttackBench.t.php`, qui déclare ses pages, ses modules et la fabrique de leurs éléments ; le reste
 * est ici, pour que tous les bancs jugent de la même façon.
 *
 * L'inventaire se lit à l'exécution, sur les pages que le routeur charge (`getPageRoutes()`). Une route posée par un
 * geste d'écriture de `ModulePage` (`$gestures`) entre au banc sans qu'on l'y déclare. Une route qui reçoit un POST
 * hors de ces gestes (`->post()`) ne dit pas où elle lit son élément : elle se rejoue quand `POSTS` le dit, ou se
 * déclare dans `OUTSIDE` avec la raison qui la laisse dehors et le lot qui la prendra. Une route `->get()` non plus :
 * elle se rejoue quand `getGetRoutes()` le dit, ou se déclare dans `EXCEPTIONS` dans les cas que dit la liste
 * ci-dessous.
 *
 * Un banc qui rejoue aussi les lectures (`replaysReads()`) y ajoute les gestes qui lisent un élément désigné par son
 * identifiant (`$gesturesRead`, le formulaire de modification compris), joués en `GET` quand la route le sert : B ne
 * doit rien lire de A, et une lecture qu'il obtient est une brèche comme une écriture.
 *
 * Chaque route est jouée sur un élément neuf de A (F1 du décor), posé par la fabrique de son module :
 * - par l'administrateur de B (F2), avec `structure` à A puis à B : la page doit refuser l'élément avant son action,
 *   sans qu'aucune requête d'écriture parte pendant le rejeu, et la ligne de A doit se relire identique après ;
 * - pour un banc de la comptabilité (`hasReader()`), par un lecteur qui n'est pas membre de A et la lit pourtant,
 *   le conseiller d'un groupe auquel A partage sa production (`productionObserve`), avec `structure` à A : lire la
 *   structure ne donne le droit ni d'écrire sur aucun de ses éléments, ni de lire ceux de sa comptabilité. L'administrateur de B lit lui aussi A, membre du
 *   même groupe : (c) ajoute un lecteur qui n'a de rôle de comptabilité dans aucune structure ;
 * - par l'administrateur de A, le témoin : il doit passer les contrôles de la page, sans quoi le refus fait à B
 *   tiendrait à l'état de l'élément et non à la structure. Un témoin refusé laisse la route non jugée.
 *
 * Un refus levé dans l'action d'un geste compte comme un passage, sauf quand il nomme par une borne l'élément de la
 * route, ou la structure de A si l'attaque (b) se joue aussi, et que le témoin va plus loin (`isRefusedInAction()`), ou
 * quand le banc le reconnaît (`isRefusedResponse()`). Le témoin, lui, passe encore quand un refus de l'action ou une
 * erreur PHP l'arrête (`isStopped()`) : il a franchi tout ce qui précède, et ce qui suit n'est pas éprouvé. Le banc le
 * mène au bout par `ELEMENTS` et `INPUTS`, ou déclare la route dans `getWitnessStopped()`, en cliquet. Un témoin qui
 * finit sur un `FailAction`, une saisie que la page refuse, ou sur un renvoi avant la fin de l'action, n'y est pas compté.
 *
 * Un élément qui vit dans la base de sa structure (`structure_<id>`, paquets de `StructureSetting::getPackages()`)
 * se fabrique et se relit sous la connexion de A. Ses identifiants ne sont uniques que dans cette base : l'attaque
 * (b) n'éprouve la frontière que si aucun identifiant de A qu'elle poste, celui de l'élément de la route comme ceux
 * des éléments que le banc fabrique en plus (`fabricate()`), n'existe dans la base de B, ce que le banc vérifie avant
 * de la jouer, faute de quoi B toucherait légitimement sa propre ligne.
 *
 * Une brèche (B passe, ou la ligne de A change) et une route non jugée se déclarent dans le banc, chacune avec sa
 * raison, en cliquet : une brèche nouvelle échoue, une brèche fermée aussi, jusqu'à ce que sa déclaration parte. Une
 * brèche se corrige dans un lot à part (décidé le 2026-12-04).
 *
 * Ce que le banc déclare, en constantes de sa classe :
 * - `PAGES` : les dossiers de pages du paquet ;
 * - `MODULES` : les modules dont il fabrique un élément, `UNCOVERED` ceux qu'il ne fabrique pas, avec la raison ;
 * - `ELEMENTS` : route => élément, quand ce n'est pas celui de la fabrique de son module ;
 * - `INPUTS` : route => ce que le témoin doit poster de plus pour passer les contrôles, et que B poste aussi ;
 * - `POSTS` : route `->post()` rejouée => [élément, champ qui le désigne] ; une liste s'écrit `ids`, ou d'un champ
 *   suffixé de `[]` (`catalogs[]`), qui reçoit l'identifiant de l'élément seul dans sa liste ;
 * - `getGetRoutes()` : de même pour les routes `->get()` rejouées, jouées en `GET` ;
 * - `getAddressInputs()` : route de `POSTS` => les champs qu'elle lit dans son adresse (`GET()`) et non dans son corps ;
 * - `getCreateRoutes()` : route de création => [parent, champ qui le désigne], rejouée sans identifiant d'élément ;
 * - `ATTACK_A_ONLY` : route => raison, pour une route qui lit son élément sur la structure postée (`getElement()`) : B
 *   n'y est rejoué qu'avec `structure` à A, l'attaque (b) visant alors la ligne de B elle-même, qu'il a le droit d'écrire ;
 * - `getBoundedInAttackB()` : les routes de `POSTS` et de `getGetRoutes()` dont l'attaque (b) se juge sur la seule
 *   ligne de A ;
 * - `getStructureFields()` : route => le champ qui nomme la structure que la page ouvre, quand ce n'est pas
 *   `structure` ou que la route y désigne aussi son élément, `getStructureAimed()` la structure de B mise à la place, et
 *   `getStructureFieldsPending()` : route => raison, pour une route qui ouvre sa structure ainsi et que le banc
 *   n'attaque pas encore sur la structure de B ; `getStructureBounds()` : module => raison, pour le refus sans
 *   identifiant que lève la recherche d'un élément de A par la structure de B ; `getAimedOwnInput()` : ce que B poste
 *   à la place de l'élément de A pour passer sur sa structure, quand le refus ne nomme pas cet élément ;
 *   `getRolledBackInAimed()` : la route dont la page annule la transaction en refusant B ;
 * - `getWitnessStopped()` : route => raison, pour un témoin qui passe les contrôles et s'arrête dans l'action ;
 * - `getTokenRoutes()` : les routes `->post()` qu'un agent appelle sans session, par jeton ou anonymes, avec
 *   `createToken()` et `getTokenBody()` (plus bas) ;
 * - `getAddressRoutes()` : les routes qui lisent leur élément et leur structure dans l'adresse (un jeton, un fqn),
 *   avec `getAddress()`, `setOwnElement()`, `getStructureAddress()` et `detachElement()` (plus bas) ;
 * - `getTeamPages()` : les fichiers de pages que `validateSuper()` ferme à qui n'est pas de l'équipe, dont toutes les
 *   routes se rejouent par `attackTeamRoute()` ;
 * - `getGuestRoutes()` : les routes `->post()` qu'on appelle sans compte (`checkAnonymous()`), avec leur saisie ;
 * - `EXCEPTIONS`, `OUTSIDE`, `BREACHES`, `UNJUDGED` : les routes laissées hors du rejeu, et les verdicts en cliquet.
 *   Une page qui ouvre la structure postée et en lit les données se rejoue sur la structure de A, par `getGetRoutes()`
 *   et `ATTACK_A_ONLY` : elle désigne la structure, et seul le rejeu éprouve la garde qui la borne. `EXCEPTIONS` garde
 *   les pages qui ne lisent rien d'une structure, et celles de toutes les structures que l'équipe seule ouvre.
 *
 * Décor : F1 et F2 du décor commun (`FixtureLib`) et leurs administrateurs ; chaque élément est créé dans la
 * transaction de la méthode, annulée en tearDown().
 */
trait AttackBenchFixture {

	use PageReplayFixture;

	/** Les gestes de `ModulePage` qui écrivent sur un élément désigné par son identifiant. */
	private static array $gestures = ['doUpdate', 'doUpdateProperties', 'doDelete', 'write', 'quick', 'writeCollection', 'doUpdateCollectionProperties'];

	/**
	 * Les gestes de `ModulePage` qui reçoivent un POST sans écrire sur un élément désigné, que le banc ne rejoue donc
	 * pas, avec le lot du chantier qui les prendra.
	 */
	private static array $gesturesElsewhere = [
		'doCreate' => 'création, sans élément désigné : son parent se rejoue par getCreateRoutes(), avec les créations de L6b et L6c',
		'create' => 'formulaire de création, sans élément désigné : son parent se rejoue par getCreateRoutes(), avec les créations de L6b et L6c',
		'update' => 'formulaire de modification : rejoué quand le banc du paquet rejoue les lectures (replaysReads(), L5b à L5d)',
		'read' => 'lecture d\'un élément : rejouée quand le banc du paquet rejoue les lectures (replaysReads(), L5b à L5d)',
	];

	/** Les gestes de `ModulePage` qui créent un élément, rejoués quand le banc les déclare dans `getCreateRoutes()`. */
	private static array $gesturesCreate = ['create', 'doCreate'];

	/** Le suffixe de la clé d'une branche de création, quand sa route est aussi rejouée sur un élément. */
	private const CREATION = ' (création)';

	/** Les deux façons dont une route de `getTokenRoutes()` reconnaît qui l'appelle. */
	protected const BEARER = 'bearer';
	protected const ANONYMOUS = 'anonymous';

	/** Ceux qui reçoivent une liste d'identifiants, `ids[]`, au lieu d'un `id`. */
	private static array $gesturesCollection = ['writeCollection', 'doUpdateCollectionProperties'];

	/** B, l'administrateur de F2, attaque ; le témoin est l'administrateur de A, F1 (`FixtureLib::USERS`). */
	private static string $attacker = 'decor.f2.admin@example.org';
	private static string $witness = 'decor.f1.admin@example.org';

	/** Conseiller de G3, où F1 partage sa production : il lit F1 sans en être membre (`Structure::canRead()`). */
	private static string $reader = 'decor.g3.conseiller@example.org';

	/**
	 * Le témoin des pages de l'équipe (`getTeamPages()`) : membre d'aucune structure, sans moyen de se connecter, il ne
	 * tient de l'équipe que le temps de son rejeu (`replayWithAdmin()`).
	 */
	private static string $team = 'decor.sans.structure@example.org';

	private \user\User $eUserAttacker;
	private \user\User $eUserWitness;
	private \user\User $eUserReader;
	private \user\User $eUserTeam;

	private array $breaches = [];
	private array $unjudged = [];

	/** Les routes dont le témoin s'est arrêté dans l'action (`isStopped()`), et celles qu'il a menées au bout, avec ce qu'il a obtenu. */
	private array $stopped = [];
	private array $finished = [];

	/** Les routes de `getTokenRoutes()` rejouées par `attackPosts()`, route => TRUE. */
	private array $tokenPlayed = [];

	/** Les routes de `getAddressRoutes()` rejouées par `attackPosts()`, route => TRUE. */
	private array $addressPlayed = [];

	/** Les routes des pages de l'équipe et celles de `getGuestRoutes()` rejouées, route => TRUE. */
	private array $teamPlayed = [];
	private array $guestPlayed = [];

	/** Les éléments de A que le rejeu de la route en cours poste, module => identifiants (`fabricate()`). */
	private array $fabricated = [];

	/**
	 * Sur toutes les méthodes du banc, les routes de `getStructureFields()` dont l'attaque (b) visée s'est jouée, et les
	 * modules de `getStructureBounds()` qu'un refus de cette attaque a nommés (`finalize()`).
	 */
	private array $aimedPlayed = [];
	private array $boundsUsed = [];

	/**
	 * Le banc rejoue aussi les lectures de ses modules (`$gesturesRead`). Chaque banc y passe dans son lot (L5a à L5d du
	 * chantier 15b), sans que les autres changent de verdict.
	 */
	protected static function replaysReads(): bool {
		return FALSE;
	}

	/**
	 * Les routes `->get()` rejouées, route => [élément, champ qui le désigne], comme `POSTS`. Une méthode et non une
	 * constante : chaque banc déclare toutes les constantes du trait, et seuls ceux qui rejouent un `->get()` la
	 * redéfinissent.
	 */
	protected static function getGetRoutes(): array {
		return [];
	}

	/**
	 * Les champs qu'une route de `POSTS` lit dans son adresse (`GET()`) et non dans son corps, route => noms : le champ
	 * de l'élément ou d'`INPUTS`. Une méthode et non une constante, comme `getGetRoutes()`.
	 */
	protected static function getAddressInputs(): array {
		return [];
	}

	/**
	 * Les routes de création rejouées, route => [parent, champ qui le désigne] : un geste `create` ou `doCreate` de
	 * `ModulePage`, dont `getCreateElement()` lit le parent dans l'entrée, ou la branche sans identifiant d'une route
	 * aussi rejouée par `POSTS` ou `getGetRoutes()`, qui sert un tunnel de création. Celle-ci se juge sous sa propre clé,
	 * `<route> (création)` (`CREATION`), que `BREACHES`, `UNJUDGED`, `ATTACK_A_ONLY` et `INPUTS` emploient.
	 *
	 * Rien n'y est créé par B quand la route refuse : la brèche se lit à toute écriture du rejeu, la ligne du parent
	 * relue avec. Une méthode et non une constante, comme `getGetRoutes()`.
	 */
	protected static function getCreateRoutes(): array {
		return [];
	}

	/** Un élément neuf de A pour un module de `MODULES`, ou une variante nommée dans `ELEMENTS`, `POSTS` ou `getGetRoutes()`. */
	abstract protected function createElement(string $element): \Element;

	/**
	 * Fabrique un élément de A que le rejeu poste, et le retient avec son module : un refus de l'attaque (b) visée qui
	 * porte un identifiant ne compte que s'il nomme l'un d'eux, module et identifiant ensemble (`isRefusedOnElement()`),
	 * l'auto-incrément valant par table, et l'attaque (b) ne se joue que si aucun n'existe dans la base de B
	 * (`getPresentInAttacker()`). Seule à appeler `createElement()` : un banc qui surcharge `getInput()` y fabrique de
	 * même ce qu'il poste, ce que `assertInventory()` vérifie dans son source.
	 */
	protected function fabricate(string $element): \Element {

		$eElement = $this->createElement($element);
		$this->fabricated[$eElement->getModule()][] = $eElement['id'];

		return $eElement;

	}

	/**
	 * La valeur que le rejeu poste pour un champ de `INPUTS` : un module de `MODULES` y désigne un élément neuf de A, que
	 * le banc fabrique. Un banc qui poste une valeur calculée (un taux de TVA du pays) la résout ici.
	 */
	protected function getInput(string $name, mixed $value): mixed {

		if(is_string($value) and in_array($value, static::MODULES, TRUE)) {
			return $this->fabricate($value)['id'];
		}

		return $value;

	}

	/**
	 * Ce qu'une route peut écrire ailleurs que sur la ligne de l'élément, relu avec elle : des lignes filles qu'un geste
	 * ajouterait sans toucher à son parent.
	 */
	protected function getTrace(\Element $eElement): array {
		return [];
	}

	/**
	 * Une réponse qui refuse l'élément sans que le trait sache la lire : une page qui répond à un appareil par un verdict
	 * qu'il lit, plutôt que par un 403 que la chaîne ajax lui rendrait en 200, un `FailAction`, ou un `\NotAction` qui ne
	 * nomme rien. Elle vaut pour toutes les routes du banc, dans l'action d'un geste de `ModulePage` comprise : le banc la
	 * reconnaît à ce qu'elle a de propre.
	 */
	protected function isRefusedResponse(\Throwable $thrown): bool {
		return FALSE;
	}

	/**
	 * Route => raison, pour une route `->post()` ou `->get()` qui borne son élément à la structure postée sans rien
	 * lever quand elle n'y trouve rien : en (b), B y répond comme le témoin et sa requête d'écriture part, bornée à zéro
	 * ligne. Ce rejeu ne se juge alors que sur la ligne de A, qui doit se relire identique. Pour une route qui ne fait
	 * que lire, l'empreinte ne bouge jamais et (b) ne juge rien : la frontière est la base de B, où l'identifiant de A
	 * n'existe pas, et seules (a) et (c) éprouvent la route.
	 */
	protected function getBoundedInAttackB(): array {
		return [];
	}

	/**
	 * Route => le champ qui nomme la structure que la page ouvre, quand ce n'est pas `structure` : l'identifiant d'une
	 * `StructurePage` (`/ferme/{id}/...`), ou un champ d'`INPUTS`. Une telle page ne lit pas la `structure` postée, et
	 * l'attaque (b) y rejouerait (a). C'est aussi `structure` pour une route de `POSTS` qui y désigne son élément, la
	 * structure, et y cherche un autre élément posté : sans elle, la route serait dans `ATTACK_A_ONLY`. L'attaque (b)
	 * met donc dans ce champ la structure de B (`getStructureAimed()`), et garde à A les éléments que la route désigne
	 * en plus : B passe les contrôles de la page sur sa structure, et la borne qui cherche l'élément de A parmi ceux de
	 * la structure de l'adresse doit le refuser (`judgeAimed()`). Une méthode et non une constante, comme
	 * `getGetRoutes()` : un trait ne laisse pas redéfinir sa constante.
	 *
	 * @return array<string, string>
	 */
	protected static function getStructureFields(): array {
		return [];
	}

	/**
	 * La structure de B que l'attaque (b) visée met dans le champ de `getStructureFields()` à la place de `$structure`,
	 * celle de A que la page ouvre pour le témoin, ou NULL quand le champ ne désigne pas une structure de A : F2 à la
	 * place de F1. Un banc dont la page ouvre une autre structure du témoin (un groupe qu'il administre le temps de la
	 * transaction) y nomme celle que B tient de même, et la lui prépare dans `replayAimed()`.
	 */
	protected static function getStructureAimed(int $structure): ?int {
		return ($structure === FixtureLib::F1) ? FixtureLib::F2 : NULL;
	}

	/**
	 * Route => raison, pour une route qui ouvre la structure de A par un autre champ que `structure` et y désigne
	 * autre chose, que le banc n'attaque pas encore sur la structure de B (`getStructureFields()`). `attackRoute()` y
	 * exige chaque route que `getAimableInput()` reconnaît et que le banc ne vise pas, et seulement elles ; une route
	 * d'`ATTACK_A_ONLY` y entre aussi. `AttackBenchSentinel` compte ces routes par banc, en cliquet.
	 *
	 * @return array<string, string>
	 */
	protected static function getStructureFieldsPending(): array {
		return [];
	}

	/**
	 * Module => raison, pour un refus de l'attaque (b) visée qui nomme un module sans identifiant : la recherche d'un
	 * élément par la structure de l'adresse et une valeur postée de A, qui ne trouve rien pour B (le rattachement d'une
	 * ferme à l'AMAP postée, `amap\Producer`). Un refus qui nomme un identifiant se juge sans déclaration, sur les
	 * valeurs postées (`isRefusedOnElement()`).
	 *
	 * @return array<string, string>
	 */
	protected static function getStructureBounds(): array {
		return [];
	}

	/**
	 * Route => raison, pour une route de `getStructureFields()` dont la page lit l'élément par le champ de structure et non
	 * par son identifiant : la configuration d'une AMAP, une par structure. Sur la structure de B, B atteint le sien et
	 * passe, à bon droit. Son attaque (b) visée poste l'identifiant de l'élément de A et se juge sur lui
	 * (`judgeAimedOwn()`) : B doit passer, sans écrire la ligne de A ni recevoir sa vue.
	 *
	 * @return array<string, string>
	 */
	protected static function getStructureFieldsOwnElement(): array {
		return [];
	}

	/**
	 * Le contre-témoin d'une attaque (b) visée : les champs que B y poste à la place de ceux de A, avec un élément que sa
	 * structure tient ou a rejoint, ou une liste vide quand la route n'en a pas besoin. Une création refusée par le
	 * `validate` du geste (`canCreate`, `acceptCreate`) ne nomme pas l'élément de A : le refus ne tient à lui que si B,
	 * avec la même requête sur le sien, finit comme le témoin (`judgeAimed()`). L'élément de B sort de la même fabrique
	 * que celui de A, dans le même état, sans `fabricate()`, qui retient les éléments de A.
	 */
	protected function getAimedOwnInput(string $key): array {
		return [];
	}

	/**
	 * Route => raison, pour une route de `getStructureFields()` dont la page refuse B par un `rollBack()`, qui annule la
	 * transaction du test avec la sienne (`ModuleModel::rollBack()` vide la pile, quel que soit l'étage). Elle se joue la
	 * dernière de sa méthode, et son attaque (b) visée après le témoin et le contre-témoin : rien de ce que le banc a
	 * fabriqué ne lui survit. Une par banc, pour la même raison.
	 *
	 * @return array<string, string>
	 */
	protected static function getRolledBackInAimed(): array {
		return [];
	}

	/**
	 * Route => raison, pour une route dont le témoin passe les contrôles et s'arrête dans l'action, sur un `\NotAction` ou
	 * une erreur PHP (`isStopped()`) : les gardes qui précèdent l'arrêt sont éprouvées, ce qui suit ne l'est par aucune
	 * attaque. La raison dit ce qui manque au témoin pour aller au bout : une saisie, un état, un service extérieur que le
	 * banc n'appelle pas, ou un défaut de la page. `attackRoutes()` y exige chaque route arrêtée. Une route déclarée dont le
	 * témoin finit sur un `FailAction` y reste, la saisie que la page refuse n'étant pas un bout. `AttackBenchSentinel`
	 * compte les déclarations par banc, en cliquet.
	 *
	 * Mener le témoin au bout n'éprouve pas la borne d'un second élément que la route désigne (un règlement, une date, une
	 * ligne) : B poste toujours l'élément de A, sur lequel la page le refuse d'abord. B joue le sien avec le second de A dans
	 * `AttackBenchSecondFixture`, pour les routes que le banc y déclare.
	 *
	 * @return array<string, string>
	 */
	protected static function getWitnessStopped(): array {
		return [];
	}

	/**
	 * Les routes `->post()` qu'un agent appelle sans session : route => [`BEARER`, élément] pour une route qui lit un
	 * jeton dans l'en-tête `Authorization`, [`ANONYMOUS`, NULL] pour une route ouverte à tous qui ne lit que son corps.
	 * Le rejeu sous session n'y juge rien, B et le témoin y recevant le même refus. Une méthode et non une constante,
	 * comme `getGetRoutes()`.
	 *
	 * Une route `BEARER` se joue sur un élément neuf de A, désigné par le corps (`getTokenBody()`), que la base de B ne
	 * porte pas sous le même identifiant (`getPresentInAttacker()`). Dans chaque attaque, ni l'élément dans la réponse
	 * (`isElementRead()`), ni la ligne de A changée :
	 * - le témoin, sans session, avec un jeton de l'administrateur de A émis sur A (`createToken()`), doit recevoir une
	 *   réponse 2xx qui porte l'élément, sans quoi la route reste non jugée : le jeton seul suffit ;
	 * - (a) le jeton de l'administrateur de B émis sur B, sous la session de l'administrateur de A : B doit recevoir une
	 *   réponse 2xx, preuve que son jeton l'a fait entrer, sans quoi la route reste non jugée (un refus de son compte ou de
	 *   son offre ne dirait rien de la frontière), et la session de A ne lui ouvre rien ;
	 * - (n) le jeton de l'administrateur de B émis sur A, sans session : un compte qui n'administre pas A ;
	 * - (s) la session de l'administrateur de A sans jeton, sans écriture : la page ne retombe pas sur la session ;
	 * - (q) le jeton du témoin hors de l'en-tête, dans `?access_token=` et dans le champ `access_token` d'un corps
	 *   objet JSON, sans session.
	 * Le jugement vaut pour la porte de la route et le corps que le banc poste : une autre lecture derrière la même porte
	 * (un autre outil, une autre route lue) se juge dans les tests de ce qu'elle lit.
	 *
	 * Une route `ANONYMOUS` se joue sans compte, où elle doit répondre 2xx, puis sous la session de l'administrateur de
	 * A, où elle doit rendre le même statut après le même nombre de requêtes d'écriture. Elle est comptée jugée sur ce
	 * seul point, que la session ne lui ouvre rien : ce qu'elle écrit, et si une ligne écrite porte le compte connecté,
	 * ne se lit pas ici (le rejeu compte les requêtes sans lire leurs lignes), mais à la passe /security de son lot.
	 *
	 * Ce que le rejeu ne voit pas : une écriture d'une route `BEARER` hors de la ligne de A et de sa trace
	 * (`getTrace()`), un en-tête propre à la route qui désignerait une autre structure, une route au jeton servie en
	 * `->get()`.
	 *
	 * @return array<string, array{0: string, 1: ?string}>
	 */
	protected static function getTokenRoutes(): array {
		return [];
	}

	/**
	 * Les fichiers de pages de l'administration du site, fermés à l'entrée par `validateSuper()` (`ConnectionLib`) à qui
	 * n'est pas de l'équipe. Toutes leurs routes, gestes, `->post()`, `->get()` et créations, se rejouent par
	 * `attackTeamRoute()`, sur un élément neuf quand la route en désigne un par `ELEMENTS`, sa fabrique, `POSTS` ou
	 * `getGetRoutes()`, sans élément sinon :
	 * - par l'administrateur de B (a), puis par celui de A (e), qui gère la structure de l'élément : chacun doit être
	 *   refusé par `validateSuper()` lui-même, sans requête d'écriture ni ligne changée. Un refus venu d'ailleurs, un
	 *   `canDecide()` ou un `canWrite()` qui lit aussi le rôle de l'équipe, est une brèche (décidé le 2026-12-14) : il
	 *   tient à l'élément, et disparaîtrait sans rien dire avec lui ;
	 * - par le témoin de l'équipe, le compte du décor sans structure, que la liste de l'équipe (`UserSetting::$admin`)
	 *   nomme seul le temps de son rejeu : refusé, la route est non jugée, comme ailleurs. Pendant (a) et (e), la liste
	 *   est vide, et celle du poste n'entre dans aucun jugement.
	 *
	 * Ni l'attaque (b), ni le lecteur (c), ni le jeton : la garde est à l'entrée de la page, avant toute structure postée,
	 * et le rôle de l'équipe tombe sous un jeton de l'API (`ConnectionLib::isSuper()`, jugé par
	 * `base/user/test/SuperInviolable.t.php`).
	 *
	 * Ce que le rejeu ne voit pas : le rôle de l'équipe lu hors de ces pages (`isSuper()` dans une page ordinaire, que
	 * son banc rejoue sans témoin de l'équipe) ; ce qu'une route sans élément lit pour le témoin, jugée sur le refus
	 * des deux autres seulement ; la ligne que le témoin inscrit au journal de l'administration (`AdminLogLib::record()`),
	 * que le banc n'ouvre pas.
	 *
	 * @return string[] les chemins des fichiers depuis la racine du dépôt
	 */
	protected static function getTeamPages(): array {
		return [];
	}

	/**
	 * Les routes `->post()` qu'on appelle sans compte, la connexion et la création d'un compte, que la page ferme à toute
	 * session (`ConnectionLib::checkAnonymous()`), route => saisie, postée dans `$_POST` comme un formulaire et lue par
	 * `getInput()`. Chacune se joue sans compte, où elle doit aboutir, puis sous la session de l'administrateur de A (s),
	 * où `checkAnonymous()` doit la renvoyer sans requête d'écriture. La session et la limite des inscriptions par
	 * adresse se vident après chaque rejeu.
	 *
	 * Ce que le rejeu ne voit pas : la limite des tentatives d'une connexion, et ce que la route écrit sans compte, jugé
	 * par les tests de la page.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected static function getGuestRoutes(): array {
		return [];
	}

	/**
	 * Le jeton que la page de `$key` accepte pour `$eUser` sur `$structure`, fabriqué dans la transaction de la méthode,
	 * sans le préfixe `Bearer`.
	 */
	protected function createToken(string $key, \user\User $eUser, int $structure): string {
		throw new \LogicException($key.' : la route est déclarée dans getTokenRoutes() sans que le banc fabrique son jeton (createToken())');
	}

	/**
	 * Le corps brut que le rejeu poste sur `$key`, qui désigne `$eElement`. `$eElement` vaut NULL pour une route
	 * `ANONYMOUS`, qui ne désigne rien (`\Element` est abstraite, et n'a pas d'élément vide à passer).
	 */
	protected function getTokenBody(string $key, ?\Element $eElement): string {
		throw new \LogicException($key.' : la route est déclarée dans getTokenRoutes() sans que le banc écrive son corps (getTokenBody())');
	}

	/**
	 * La réponse d'une route de `getTokenRoutes()` porte `$eElement` : par défaut, une clé `id` qui vaut son identifiant,
	 * sous la racine du corps JSON, et dans les chaînes qui sont elles-mêmes du JSON (le texte d'un résultat MCP). Un banc
	 * dont la réponse nomme l'élément autrement la lit ici.
	 *
	 * @param array{status: int, body: string} $response
	 */
	protected function isElementRead(string $key, array $response, \Element $eElement): bool {

		$body = json_decode($response['body'], TRUE);

		// L'`id` de la racine est celui du message (JSON-RPC), que la réponse recopie de la requête
		return (is_array($body) and self::hasId(array_diff_key($body, ['id' => TRUE]), $eElement['id']));

	}

	/**
	 * Le statut et le corps de la réponse qu'une route de `getTokenRoutes()` a levée, ou NULL quand elle n'a rien
	 * rendu de tel : une erreur, une action du cadriciel. Un banc dont la page répond autrement qu'en PSR-7 la lit ici.
	 *
	 * @return array{status: int, body: string}|null
	 */
	protected function readTokenResponse(\Throwable $thrown): ?array {

		if($thrown instanceof \api\PsrResponseAction === FALSE) {
			return NULL;
		}

		$response = new \ReflectionProperty(\api\PsrResponseAction::class, 'response')->getValue($thrown);

		return [
			'status' => $response->getStatusCode(),
			'body' => (string)$response->getBody(),
		];

	}

	private static function hasId(mixed $value, int $id): bool {

		if(is_string($value)) {
			$value = json_decode($value, TRUE);
		}

		if(is_array($value) === FALSE) {
			return FALSE;
		}

		foreach($value as $name => $item) {

			if(($name === 'id' and $item === $id) or self::hasId($item, $id)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Les routes qui lisent leur élément et leur structure dans leur adresse (`GET()`), et non dans un champ posté :
	 * route => [élément, champ ouvrant, champ de structure]. Le champ ouvrant (un jeton) ouvre l'élément à qui tient
	 * l'adresse, sans autre droit ; NULL quand la page pèse aussi la session. Le champ de structure (un fqn) nomme la
	 * structure que la page ouvre ; NULL quand l'adresse n'en porte pas. Rejouées par `attackPosts()`
	 * (`attackAddressRoute()`), gestes de `ModulePage`, `->post()` et `->get()` confondus.
	 *
	 * Le jeton étant le droit, B qui tient l'adresse entière de A passe à bon droit : le banc juge que la page lie
	 * l'élément à la structure de l'adresse (b), qu'elle ne le lit pas sans le champ ouvrant, par la session ou par un
	 * identifiant posté (s), que le champ ouvrant de B ne lui ouvre rien de A (a), et qu'un élément de A rendu à une
	 * adresse seule ne s'ouvre qu'au compte de cette adresse (u, `detachElement()`).
	 *
	 * @return array<string, array{0: string, 1: ?string, 2: ?string}>
	 */
	protected static function getAddressRoutes(): array {
		return [];
	}

	/**
	 * L'adresse de `$key` qui désigne `$eElement`, champ => valeur, la structure en entier dans le champ de structure de
	 * `getAddressRoutes()`, que le rejeu écrit par `getStructureAddress()`.
	 */
	protected function getAddress(string $key, \Element $eElement): array {
		throw new \LogicException($key.' : la route est déclarée dans getAddressRoutes() sans que le banc écrive son adresse (getAddress())');
	}

	/** Ce que l'adresse porte pour `$structure` : son identifiant, ou le nom que la page y lit (un fqn). */
	protected static function getStructureAddress(int $structure): string {
		return (string)$structure;
	}

	/**
	 * La fabrique du banc (`createElement()`) pose ensuite les éléments de B (`$own`), dans l'état de ceux de A, sur la
	 * structure que `getStructureAimed()` donne à B et avec leur propre champ ouvrant, ou de nouveau ceux de A.
	 */
	protected function setOwnElement(bool $own): void {
		throw new \LogicException('une route de getAddressRoutes() se rejoue sans que le banc fabrique les éléments de B (setOwnElement())');
	}

	/** L'élément `$element` de B. Sans `fabricate()` : il n'est jamais posté pour un élément de A. */
	private function createOwnElement(string $element): \Element {

		$this->setOwnElement(TRUE);

		try {
			return $this->createElement($element);
		} finally {
			$this->setOwnElement(FALSE);
		}

	}

	/**
	 * Rend `$eElement`, l'élément de A, à une adresse sans compte, et rend le compte de cette adresse, que seul la page
	 * doit laisser ouvrir l'élément ; vide quand la route ne connaît pas d'élément sans compte (attaque (u)).
	 */
	protected function detachElement(string $key, \Element $eElement): \user\User {
		return new \user\User();
	}

	/**
	 * Joue l'attaque (b) visée d'une route, par `$replay($input, $address)`. Un banc dont B n'atteint la page que sur
	 * une structure préparée pour elle (une AMAP dont il tient le bureau) la prépare ici le temps du rejeu, et la rend
	 * comme elle était : les autres attaques jouent sur F2 telle que le décor la pose. Il peut ajouter à la saisie un
	 * élément de B, que la page garde quand elle écarte celui de A (`isRefusedAimedResponse()`).
	 *
	 * @return array{\Throwable, int}
	 */
	protected function replayAimed(string $key, array $input, array $address, \Closure $replay): array {
		return $replay($input, $address);
	}

	/**
	 * Une réponse qui refuse l'élément de A à l'attaque (b) visée sans que `readRefusal()` sache la lire : une page qui
	 * écarte en silence ce que la structure de l'adresse ne porte pas et renvoie B à sa propre structure, ou un
	 * `\NotAction` que `isRefusedOnElement()` écarte, parce qu'il ne nomme pas l'élément ou parce que l'élément de A est
	 * lui-même une structure. Le banc reconnaît alors ce refus à sa ligne dans la page, et non à sa seule forme.
	 */
	protected function isRefusedAimedResponse(string $key, \Throwable $thrown): bool {
		return FALSE;
	}

	/**
	 * Le refus est levé depuis la page `$page`, chemin sous la racine du dépôt, `$offset` lignes sous une ligne qui
	 * porte `$code` : sur elle (0), ou sur le `throw` qui suit la fin de sa condition. La ligne se relit dans la page à
	 * chaque appel, pour que le refus reconnu par `isRefusedAimedResponse()` reste celui-là quand la page bouge.
	 */
	protected function isThrownAt(\Throwable $thrown, string $page, string $code, int $offset = 0): bool {

		$file = LIME_DIRECTORY.'/'.$page;

		$lines = [];

		foreach(file($file) as $index => $line) {
			if(str_contains($line, $code)) {
				// Comptée à partir de 1
				$lines[] = $index + 1 + $offset;
			}
		}

		foreach([['file' => $thrown->getFile(), 'line' => $thrown->getLine()], ...$thrown->getTrace()] as $frame) {
			if(($frame['file'] ?? NULL) === $file and in_array($frame['line'], $lines, TRUE)) {
				return TRUE;
			}
		}

		return FALSE;

	}

	/**
	 * Le lecteur non membre rejoue les routes d'un banc de la comptabilité, où `StructureLib::load()` ouvre la page à
	 * qui lit la structure : ses pages vivent sous `accounting/`, ou ses éléments dans la base de la structure.
	 */
	private function hasReader(): bool {

		foreach(static::PAGES as $directory) {
			if(str_starts_with($directory, 'accounting/')) {
				return TRUE;
			}
		}

		foreach(static::MODULES as $module) {
			if($this->isInStructureDatabase($module)) {
				return TRUE;
			}
		}

		return FALSE;

	}

	/** Le module vit dans la base de chaque structure, `structure_<id>`, et non dans la base commune. */
	private function isInStructureDatabase(string $module): bool {
		return in_array(strstr(ltrim($module, '\\'), '\\', TRUE), StructureSetting::getPackages(), TRUE);
	}

	/**
	 * Ouvre la base de `$structure`. Un rejeu laisse la structure ouverte par la page refermée (`replayPage()`) : la
	 * base de A se rouvre avant chaque fabrique et chaque relecture de la ligne.
	 */
	private function connectStructure(int $structure): void {

		Structure::resetConnected();

		StructureLib::connectDatabase(StructureLib::getById($structure), migrate: FALSE);

	}

	/**
	 * Les éléments de A qu'une saisie poste parmi ceux que le rejeu a fabriqués (`getPostedElements()`), et dont
	 * l'identifiant existe aussi dans la base de B, où l'attaque (b) les cherche : `<module> #<id>`. Un élément de la
	 * base commune y est unique, et n'y entre pas.
	 *
	 * @return string[]
	 */
	private function getPresentInAttacker(array $values): array {

		$present = [];

		foreach($this->getPostedElements($values) as $module => $ids) {

			if($this->isInStructureDatabase($module) === FALSE) {
				continue;
			}

			$this->connectStructure(FixtureLib::F2);

			$idsPresent = $module::model()
				->whereId('IN', $ids)
				->getColumn('id');

			$this->connectStructure(FixtureLib::F1);

			foreach($idsPresent as $id) {
				$present[] = $module.' #'.$id;
			}

		}

		return $present;

	}

	/**
	 * Prépare les attaquants, dans la transaction que le `setUp()` du banc vient d'ouvrir : hors d'elle, tout ce que les
	 * fabriques écrivent resterait en base.
	 */
	protected function setUpAttackers(): void {

		if(array_filter(\ModuleModel::getTransactionStates(), fn(array $state) => ($state['stack'] >= 1 and $state['connection'])) === []) {
			throw new \LogicException('le banc se prépare hors d\'une transaction ouverte : appeler setUpAttackers() après le parent::setUp() d\'un \dev\TransactionTest');
		}

		$this->eUserAttacker = \user\UserLib::getByEmail(self::$attacker);
		$this->eUserWitness = \user\UserLib::getByEmail(self::$witness);
		$this->eUserReader = \user\UserLib::getByEmail(self::$reader);
		$this->eUserTeam = \user\UserLib::getByEmail(self::$team);

		$this->breaches = [];
		$this->unjudged = [];
		$this->stopped = [];
		$this->finished = [];

		// Ce qu'un membre de A ou de B a regardé en dernier (exercice, compte bancaire, catalogue, catégorie) vit en
		// redis, hors de la transaction du test, et la page le relit pour choisir ce qu'elle ouvre : l'exercice clos
		// qu'une autre page y a laissé ferait refuser au témoin une création sur un exercice ouvert
		// (`FinancialYearLib::loadFinancialYear()`). Sans cette mémoire, la page ouvre ce qu'elle ouvre à un membre qui
		// arrive.
		foreach([FixtureLib::F1, FixtureLib::F2] as $structure) {

			$eStructure = StructureLib::getById($structure);

			foreach(MemberLib::VIEWS_CACHED as $view) {
				MemberLib::deleteViewCached($eStructure, $view);
			}

		}

	}

	/**
	 * Chaque route d'élément du paquet appartient à un module que le banc fabrique ou déclare non couvert, chaque
	 * déclaration désigne une route qui existe encore, et chaque route `->post()` est rejouée ou déclarée.
	 */
	protected function assertInventory(): void {

		$routes = $this->getAttackRoutes();

		// Une création rejoue son parent, que createElement() fabrique : le module qu'elle crée n'a rien à fabriquer
		$modules = array_values(array_unique(array_column(array_filter($routes, fn(array $route) => ($route['gesture'] !== NULL and ($route['create'] ?? FALSE) === FALSE)), 'module')));
		sort($modules);

		$this->assertEquals([], array_values(array_diff($modules, static::MODULES, array_keys(static::UNCOVERED))), 'des modules ont des routes d\'élément que le banc ne sait pas fabriquer : les ajouter à MODULES avec leur fabrique, ou à UNCOVERED avec la raison');
		$this->assertEquals([], array_values(array_intersect(static::MODULES, array_keys(static::UNCOVERED))), 'des modules sont à la fois fabriqués et déclarés non couverts');

		$keys = array_column($routes, 'key');

		$gets = [];

		foreach($this->getPackageRoutes() as $route) {
			if(self::isGet($route)) {
				$gets[] = $route['request'].':'.$route['name'];
			}
		}

		// La copie publique n'emporte pas les pages privées à l'export (l'administration) : une route déclarée d'une telle
		// page n'y désigne rien, sans être périmée. Une page privée supprimée du dépôt laisse donc ses déclarations sans
		// rougir, et elles reprendraient une page recréée sous la même adresse.
		foreach([static::ELEMENTS, static::INPUTS, static::BREACHES, static::UNJUDGED, static::POSTS, static::getGetRoutes(), static::ATTACK_A_ONLY] as $declared) {
			$this->assertEquals([], array_values(array_diff($this->withoutAbsentPrivatePages(array_keys($declared)), $keys)), 'des routes déclarées n\'existent plus');
		}

		// Une route `->get()` d'`EXCEPTIONS` sort du rejeu sans y être jamais entrée
		$this->assertEquals([], array_values(array_diff($this->withoutAbsentPrivatePages(array_keys(static::EXCEPTIONS)), $keys, $gets)), 'des routes déclarées dans EXCEPTIONS n\'existent plus');

		// La page que getDeclaredPage() rebâtit d'une clé est bien celle de la route, sans quoi une déclaration de page privée
		// se tairait sur un chemin faux
		foreach($this->getPackageRoutes() as $route) {
			$this->assertEquals($route['file'], $this->getDeclaredPage($route['request'].':'.$route['name']), $route['request'].':'.$route['name'].' : la page rebâtie de la clé n\'est pas celle de la route');
		}

		$outside = $this->getOutsideRoutes();
		$tokens = array_keys(static::getTokenRoutes());
		$guests = array_keys(static::getGuestRoutes());
		$declared = array_merge(array_keys(static::POSTS), $tokens, $guests, ...array_values(static::OUTSIDE));

		$this->assertEquals([], array_values(array_diff($outside, $declared, array_keys(static::getAddressRoutes()), $this->getTeamKeys())), 'des routes reçoivent un POST hors des gestes de ModulePage : les rejouer par POSTS, getTokenRoutes(), getGuestRoutes() ou getAddressRoutes(), ou les déclarer dans OUTSIDE avec le lot qui les prendra');
		$this->assertEquals([], array_values(array_diff($this->withoutAbsentPrivatePages($declared), $outside)), 'des routes déclarées dans POSTS, getTokenRoutes(), getGuestRoutes() ou OUTSIDE n\'existent plus ou sont passées à un geste de ModulePage');
		$this->assertEquals([], array_values(array_intersect(array_keys(static::POSTS), array_merge(...array_values(static::OUTSIDE)))), 'des routes sont à la fois rejouées par POSTS et déclarées dans OUTSIDE');

		// Une route au jeton se rejoue sans session ni saisie : une déclaration du rejeu sous session n'y serait jamais lue
		$this->assertEquals([], array_values(array_intersect($tokens, array_merge(
			array_keys(static::POSTS),
			array_merge(...array_values(static::OUTSIDE)),
			array_keys(static::ELEMENTS + static::INPUTS + static::ATTACK_A_ONLY + static::getAddressInputs() + static::getCreateRoutes()),
			array_keys(static::getStructureFields() + static::getStructureFieldsPending() + $this->getBoundedInAttackB() + static::getWitnessStopped())
		))), 'des routes de getTokenRoutes() sont aussi déclarées pour le rejeu sous session (POSTS, OUTSIDE, ELEMENTS, INPUTS, ATTACK_A_ONLY…)');
		// Un banc qui déclare une route au jeton sans son jeton ou son corps ne l'apprendrait qu'au rejeu
		$bearers = array_filter(static::getTokenRoutes(), fn(array $token) => $token[0] === self::BEARER);
		$this->assertTrue($bearers === [] or new \ReflectionMethod($this, 'createToken')->getFileName() !== __FILE__, 'des routes BEARER sont déclarées dans getTokenRoutes() sans que le banc redéfinisse createToken()');
		$this->assertTrue(static::getTokenRoutes() === [] or new \ReflectionMethod($this, 'getTokenBody')->getFileName() !== __FILE__, 'des routes sont déclarées dans getTokenRoutes() sans que le banc redéfinisse getTokenBody()');

		$this->assertEquals([], array_keys(array_filter(static::getTokenRoutes(), fn(array $token) => (
			($token[0] === self::BEARER and is_string($token[1]) and is_subclass_of($token[1], \Element::class)) or
			($token[0] === self::ANONYMOUS and $token[1] === NULL)
		) === FALSE)), 'des routes de getTokenRoutes() ne sont ni [BEARER, classe d\'élément] ni [ANONYMOUS, NULL]');

		$this->assertEquals([], array_values(array_diff($this->withoutAbsentPrivatePages(array_keys(static::getGetRoutes())), $gets)), 'des routes de getGetRoutes() ne sont pas des ->get() hors des gestes de ModulePage');

		$this->assertAddressInventory($keys);
		$this->assertTeamInventory();

		$creates = [];

		foreach($this->getPackageRoutes() as $route) {

			$key = $route['request'].':'.$route['name'];

			if(
				in_array($route['gesture'], self::$gesturesCreate, TRUE) or
				array_key_exists($key, static::POSTS) or
				array_key_exists($key, static::getGetRoutes())
			) {
				$creates[] = $key;
			}

		}

		$this->assertEquals([], array_values(array_diff(array_keys(static::getCreateRoutes()), $creates)), 'des routes de getCreateRoutes() ne sont ni un geste create ou doCreate de ModulePage, ni une route rejouée par POSTS ou getGetRoutes()');

		$createKeys = array_map(self::getCreateKey(...), array_keys(static::getCreateRoutes()));
		$this->assertEquals([], array_values(array_intersect(array_keys(static::ELEMENTS), $createKeys)), 'des créations sont déclarées dans ELEMENTS : leur parent vient de getCreateRoutes()');
		$this->assertEquals([], array_values(array_intersect(array_keys(static::getGetRoutes()), array_keys(static::EXCEPTIONS))), 'des routes sont à la fois rejouées par getGetRoutes() et déclarées dans EXCEPTIONS');

		// Une route `->get()` lit déjà tout dans son adresse : seules celles de POSTS en séparent une partie de leur corps
		$this->assertEquals([], array_values(array_diff(array_keys(static::getAddressInputs()), array_keys(static::POSTS))), 'des routes de getAddressInputs() ne sont pas rejouées par POSTS');

		foreach(static::getAddressInputs() as $key => $names) {
			// Une route absente de POSTS, que l'assertion précédente refuse, ne poste que ses INPUTS
			$posted = [rtrim(static::POSTS[$key][1] ?? '', '[]'), ...array_keys(static::INPUTS[$key] ?? [])];
			$this->assertEquals([], array_values(array_diff($names, $posted)), $key.' : des champs de getAddressInputs() ne sont postés ni par POSTS ni par INPUTS');
		}

		// Une route désignée par `structure` poste A dans chaque attaque, le champ de l'élément l'emportant sur la structure
		// de l'attaque : son attaque (b) rejouerait (a) sans le dire
		$byStructure = array_keys(array_filter(static::POSTS + static::getGetRoutes(), fn(array $post) => $post[1] === 'structure'));

		foreach(static::getCreateRoutes() as $key => [, $field]) {
			if($field === 'structure') {
				$byStructure[] = self::getCreateKey($key);
			}
		}
		$this->assertEquals([], array_values(array_diff($byStructure, array_keys(static::ATTACK_A_ONLY), array_keys(static::getStructureFields()))), 'des routes de POSTS, de getGetRoutes() ou de getCreateRoutes() sont désignées par `structure` sans être déclarées dans ATTACK_A_ONLY ou getStructureFields()');

		$aimed = array_keys(static::getStructureFields());
		$pending = array_keys(static::getStructureFieldsPending());

		// L'égalité avec getAimableInput() se juge dans attackRoute() : une route que le banc ne rejoue pas (EXCEPTIONS, module
		// d'UNCOVERED) y échapperait, et sortirait de l'attente sans être visée
		$replayed = array_column(array_filter($routes, fn(array $route) => (
			array_key_exists($route['key'], static::EXCEPTIONS) === FALSE and
			($route['gesture'] === NULL or ($route['create'] ?? FALSE) or in_array($route['module'], static::MODULES, TRUE))
		)), 'key');

		$this->assertEquals([], array_values(array_diff($aimed, $replayed)), 'des routes de getStructureFields() n\'existent plus, ou ne sont pas rejouées (EXCEPTIONS, module d\'UNCOVERED)');
		$this->assertEquals([], array_values(array_diff($pending, $replayed)), 'des routes de getStructureFieldsPending() n\'existent plus, ou ne sont pas rejouées (EXCEPTIONS, module d\'UNCOVERED)');
		$this->assertEquals([], array_values(array_intersect($aimed, $pending)), 'des routes sont à la fois visées par getStructureFields() et en attente dans getStructureFieldsPending()');
		$this->assertEquals([], array_values(array_intersect($aimed, array_keys(static::ATTACK_A_ONLY))), 'des routes de getStructureFields() sont aussi déclarées dans ATTACK_A_ONLY, qui retire (b)');
		$this->assertEquals([], array_filter(static::getStructureFieldsPending(), fn(string $reason) => trim($reason) === ''), 'des routes de getStructureFieldsPending() n\'ont pas de raison');
		$this->assertEquals([], array_values(array_diff(array_keys(static::getStructureFieldsOwnElement()), $aimed)), 'des routes de getStructureFieldsOwnElement() ne sont pas visées par getStructureFields()');
		$this->assertEquals([], array_filter(static::getStructureFieldsOwnElement(), fn(string $reason) => trim($reason) === ''), 'des routes de getStructureFieldsOwnElement() n\'ont pas de raison');

		$rolledBack = static::getRolledBackInAimed();
		$this->assertEquals([], array_values(array_diff(array_keys($rolledBack), $aimed)), 'des routes de getRolledBackInAimed() ne sont pas visées par getStructureFields()');
		$this->assertEquals([], array_filter($rolledBack, fn(string $reason) => trim($reason) === ''), 'des routes de getRolledBackInAimed() n\'ont pas de raison');
		$this->assertTrue(count($rolledBack) <= 1, 'getRolledBackInAimed() déclare plus d\'une route : la seconde se jouerait sans ce que la première a annulé');

		$stopped = array_keys(static::getWitnessStopped());
		$this->assertEquals([], array_values(array_diff($stopped, $replayed)), 'des routes de getWitnessStopped() n\'existent plus, ou ne sont pas rejouées (EXCEPTIONS, module d\'UNCOVERED)');
		$this->assertEquals([], array_values(array_intersect($stopped, array_keys(static::UNJUDGED + static::BREACHES))), 'des routes de getWitnessStopped() sont aussi déclarées dans UNJUDGED ou BREACHES, où le témoin n\'est pas jugé');
		$this->assertEquals([], array_values(array_intersect($stopped, array_keys($this->getBoundedInAttackB() + static::getStructureFieldsOwnElement()))), 'des routes de getWitnessStopped() sont aussi déclarées dans getBoundedInAttackB() ou getStructureFieldsOwnElement(), où B n\'est pas tenu d\'être refusé : un témoin arrêté n\'y prouve rien');
		$this->assertEquals([], array_filter(static::getWitnessStopped(), fn(string $reason) => trim($reason) === ''), 'des routes de getWitnessStopped() n\'ont pas de raison');

		$bounded = array_keys($this->getBoundedInAttackB());
		$this->assertEquals([], array_values(array_diff($bounded, array_keys(static::POSTS + static::getGetRoutes()))), 'des routes jugées en (b) sur la seule ligne de A ne sont rejouées ni par POSTS ni par getGetRoutes()');
		$this->assertEquals([], array_values(array_intersect($bounded, array_keys(static::ATTACK_A_ONLY))), 'des routes jugées en (b) sur la seule ligne de A sont aussi déclarées dans ATTACK_A_ONLY, qui retire (b)');
		$this->assertEquals([], array_values(array_intersect($bounded, $aimed)), 'des routes jugées en (b) sur la seule ligne de A sont aussi dans getStructureFields(), qui juge (b) sur la structure de B');

		// Un élément que le banc poste sans fabricate() échappe au jugement du refus qui le nomme et au contrôle de son absence dans la base de B
		$this->assertEquals(0, substr_count(file_get_contents(new \ReflectionClass($this)->getFileName()), '->createElement('), 'le banc appelle createElement() sans passer par fabricate(), qui retient l\'élément posté');

		// Une route déclarée dans POSTS, getGetRoutes(), getCreateRoutes(), getTokenRoutes(), getAddressRoutes() ou getGuestRoutes(), ou d'une page de getTeamPages(), ne se rejoue que si le banc appelle attackPosts() : sans testPosts(), elle sortirait de l'inventaire sans être attaquée
		$this->assertTrue((static::POSTS === [] and static::getGetRoutes() === [] and static::getCreateRoutes() === [] and static::getTokenRoutes() === [] and static::getAddressRoutes() === [] and static::getGuestRoutes() === [] and static::getTeamPages() === []) or method_exists($this, 'testPosts'), 'des routes sont déclarées dans POSTS, getGetRoutes(), getCreateRoutes(), getTokenRoutes(), getAddressRoutes(), getGuestRoutes() ou getTeamPages() sans testPosts() qui appelle attackPosts() : elles ne sont jamais rejouées');

	}

	/**
	 * Une route de `getAddressRoutes()` existe, ne se rejoue que par `attackAddressRoute()`, et désigne ses champs dans
	 * l'adresse que le banc écrit : une déclaration du rejeu par identifiant n'y serait jamais lue.
	 *
	 * @param string[] $keys les clés des routes du paquet
	 */
	private function assertAddressInventory(array $keys): void {

		$addresses = array_keys(static::getAddressRoutes());

		if($addresses === []) {
			return;
		}

		$this->assertEquals([], array_values(array_diff($this->withoutAbsentPrivatePages($addresses), $keys)), 'des routes de getAddressRoutes() n\'existent plus');

		$this->assertEquals([], array_values(array_intersect($addresses, array_merge(
			array_keys(static::POSTS + static::getGetRoutes() + static::getCreateRoutes() + static::getTokenRoutes() + static::EXCEPTIONS),
			array_merge(...array_values(static::OUTSIDE)),
			array_keys(static::ELEMENTS + static::INPUTS + static::ATTACK_A_ONLY + static::getAddressInputs()),
			array_keys(static::getStructureFields() + static::getStructureFieldsPending() + $this->getBoundedInAttackB())
		))), 'des routes de getAddressRoutes() sont aussi déclarées pour un autre rejeu (POSTS, getGetRoutes(), getCreateRoutes(), getTokenRoutes(), OUTSIDE, ELEMENTS, INPUTS…)');

		$this->assertTrue(new \ReflectionMethod($this, 'getAddress')->getFileName() !== __FILE__, 'des routes sont déclarées dans getAddressRoutes() sans que le banc redéfinisse getAddress()');
		$this->assertTrue(new \ReflectionMethod($this, 'setOwnElement')->getFileName() !== __FILE__, 'des routes sont déclarées dans getAddressRoutes() sans que le banc redéfinisse setOwnElement()');

		$this->assertEquals([], array_keys(array_filter(static::getAddressRoutes(), fn(array $address) => (
			count($address) === 3 and
			is_string($address[0]) and
			($address[1] === NULL or is_string($address[1])) and
			($address[2] === NULL or is_string($address[2])) and
			($address[1] !== NULL or $address[2] !== NULL)
		) === FALSE)), 'des routes de getAddressRoutes() ne sont pas [élément, champ ouvrant ou NULL, champ de structure ou NULL], avec au moins un champ');

	}

	/**
	 * Les pages de `getTeamPages()` appellent `validateSuper()` et sont toutes celles du paquet qui l'appellent, dès que
	 * le banc en déclare une : un banc qui n'en déclare aucune range encore leurs routes dans `EXCEPTIONS`. Une route de
	 * ces pages ou de `getGuestRoutes()` ne se déclare pour aucun autre rejeu, où sa déclaration ne serait jamais lue.
	 *
	 * L'appel se lit dans le texte du fichier : mis en commentaire ou posé dans une seule route, il satisfait l'inventaire,
	 * et c'est le rejeu (a) et (e) de chaque route qui le rattrape.
	 */
	private function assertTeamInventory(): void {

		$files = array_values(array_unique(array_column($this->getPackageRoutes(), 'file')));
		$guarded = array_values(array_filter($files, fn(string $file) => str_contains(file_get_contents(LIME_DIRECTORY.'/'.$file), 'ConnectionLib::validateSuper(')));

		// La copie publique n'emporte pas les pages privées à l'export : une page de l'équipe absente n'y est pas périmée
		$team = array_values(array_filter(static::getTeamPages(), fn(string $file) => (\main\MainSetting::isExportPrivate($file) === FALSE or is_file(LIME_DIRECTORY.'/'.$file))));

		$this->assertEquals([], array_values(array_diff($team, $guarded)), 'des pages de getTeamPages() n\'existent plus, ou n\'appellent pas ConnectionLib::validateSuper()');

		if(static::getTeamPages() !== []) {
			$this->assertEquals([], array_values(array_diff($guarded, $team)), 'des pages appellent ConnectionLib::validateSuper() sans être déclarées dans getTeamPages(), qui rejoue leurs routes par le témoin de l\'équipe');
		}

		$teamKeys = $this->getTeamKeys();

		$this->assertEquals([], array_values(array_intersect($teamKeys, array_merge(
			array_keys(static::EXCEPTIONS + static::getCreateRoutes() + static::getTokenRoutes() + static::getAddressRoutes() + static::getAddressInputs() + static::ATTACK_A_ONLY),
			array_merge(...array_values(static::OUTSIDE)),
			array_keys(static::getStructureFields() + static::getStructureFieldsPending() + $this->getBoundedInAttackB())
		))), 'des routes des pages de getTeamPages() sont aussi déclarées pour un autre rejeu (EXCEPTIONS, OUTSIDE, getCreateRoutes(), getTokenRoutes(), getAddressRoutes(), ATTACK_A_ONLY…) : le témoin de l\'équipe les rejoue toutes');

		$this->assertEquals([], array_values(array_intersect(array_keys(static::getGuestRoutes()), array_merge(
			array_keys(static::POSTS + static::getGetRoutes() + static::getCreateRoutes() + static::getTokenRoutes() + static::getAddressRoutes() + static::EXCEPTIONS),
			array_merge(...array_values(static::OUTSIDE)),
			array_keys(static::ELEMENTS + static::INPUTS + static::ATTACK_A_ONLY + static::getAddressInputs()),
			array_keys(static::getStructureFields() + static::getStructureFieldsPending() + static::getWitnessStopped()),
			$teamKeys
		))), 'des routes de getGuestRoutes() sont d\'une page de l\'équipe, ou aussi déclarées pour un autre rejeu (POSTS, getTokenRoutes(), OUTSIDE, ELEMENTS, INPUTS…), où leur déclaration ne serait jamais lue');

	}

	/** Les clés des routes des pages de `getTeamPages()`. */
	private function getTeamKeys(): array {

		$keys = [];

		foreach($this->getPackageRoutes() as $route) {

			if(self::isTeamRoute($route)) {
				$keys[] = $route['request'].':'.$route['name'];
			}

		}

		return $keys;

	}

	/** La route est d'une page de `getTeamPages()`. */
	private static function isTeamRoute(array $route): bool {
		return in_array($route['file'], static::getTeamPages(), TRUE);
	}

	/** La route est le `->post()` d'une clé de `getGuestRoutes()`. */
	private static function isGuestRoute(array $route): bool {
		return (self::isOutside($route) and array_key_exists($route['request'].':'.$route['name'], static::getGuestRoutes()));
	}

	/** Les routes que le banc rejoue : celles de `getAddressRoutes()`, marquées `address`, celles des pages de `getTeamPages()`, marquées `team`, celles de `getGuestRoutes()`, marquées `guest`, celles des gestes de `$gestures`, de `$gesturesRead` quand le banc rejoue les lectures, puis celles de `POSTS`, de `getGetRoutes()` et de `getTokenRoutes()`, puis les créations de `getCreateRoutes()`, sous la clé de `getCreateKey()`. */
	private function getAttackRoutes(): array {

		$routes = [];

		foreach($this->getPackageRoutes() as $route) {

			$route['key'] = $route['request'].':'.$route['name'];

			if(array_key_exists($route['key'], static::getAddressRoutes())) {

				$route['address'] = static::getAddressRoutes()[$route['key']];
				$routes[] = $route;

				continue;

			}

			// Une page de l'équipe se rejoue en entier, ses créations comprises, sans parent : `attackModule()` en prend les
			// gestes, `attackPosts()` le reste
			if(self::isTeamRoute($route)) {

				$route['team'] = TRUE;
				$route['create'] = in_array($route['gesture'], self::$gesturesCreate, TRUE);

				if(array_key_exists($route['key'], static::POSTS) or array_key_exists($route['key'], static::getGetRoutes())) {
					[$route['element'], $route['field']] = static::POSTS[$route['key']] ?? static::getGetRoutes()[$route['key']];
				}

				$routes[] = $route;

				continue;

			}

			if(self::isGuestRoute($route)) {

				$route['guest'] = static::getGuestRoutes()[$route['key']];
				$routes[] = $route;

				continue;

			}

			if(self::isReplayed($route) === FALSE) {
				continue;
			}

			if($route['gesture'] !== NULL) {

				// La propriété qu'un `quick` accepte en premier, celle que le rejeu lui demande
				if($route['gesture'] === 'quick') {
					$property = array_key_first($route['variables']['propertiesAllowed']);
					$route['quick'] = is_int($property) ? $route['variables']['propertiesAllowed'][$property] : $property;
				}

				$routes[] = $route;

			} else if(self::isTokenRoute($route)) {

				[$route['token'], $route['element']] = static::getTokenRoutes()[$route['key']];
				$routes[] = $route;

			} else {

				[$route['element'], $route['field']] = static::POSTS[$route['key']] ?? static::getGetRoutes()[$route['key']];
				$routes[] = $route;

			}

		}

		foreach($this->getPackageRoutes() as $route) {

			$key = $route['request'].':'.$route['name'];

			if(array_key_exists($key, static::getCreateRoutes())) {

				[$route['element'], $route['field']] = static::getCreateRoutes()[$key];
				$route['key'] = self::getCreateKey($key);
				$route['create'] = TRUE;

				$routes[] = $route;

			}

		}

		return $routes;

	}

	/** La clé sous laquelle la création de `$key` se juge : suffixée quand la route est aussi rejouée sur un élément. */
	private static function getCreateKey(string $key): string {

		if(array_key_exists($key, static::POSTS) or array_key_exists($key, static::getGetRoutes())) {
			return $key.self::CREATION;
		}

		return $key;

	}

	/**
	 * Les routes qui reçoivent un POST sans passer par un geste de `ModulePage` : `->post()` d'une `Page` nue ou d'une
	 * `ModulePage`.
	 *
	 * @return string[]
	 */
	private function getOutsideRoutes(): array {

		$keys = [];

		foreach($this->getPackageRoutes() as $route) {

			if(self::isOutside($route)) {
				$keys[] = $route['request'].':'.$route['name'];
			}

		}

		return $keys;

	}

	/**
	 * La route est rejouée par le banc : posée par un geste de `$gestures`, ou de `$gesturesRead` quand le banc rejoue
	 * les lectures, ou déclarée dans `POSTS`, `getGetRoutes()`, `getTokenRoutes()` ou `getAddressRoutes()`. Une création
	 * ne l'est que par `getCreateRoutes()` ou `getAddressRoutes()`, que `getJudgment()` lit à part.
	 */
	private static function isReplayed(array $route): bool {
		return (
			array_key_exists($route['request'].':'.$route['name'], static::getAddressRoutes()) or
			in_array($route['gesture'], self::$gestures, TRUE) or
			(in_array($route['gesture'], self::$gesturesRead, TRUE) and static::replaysReads()) or
			array_key_exists($route['request'].':'.$route['name'], static::POSTS) or
			array_key_exists($route['request'].':'.$route['name'], static::getGetRoutes()) or
			self::isTokenRoute($route)
		);
	}

	/**
	 * La route est le `->post()` d'une clé de `getTokenRoutes()`. Un `->get()` de la même adresse porte la même clé :
	 * il se juge à part, et son `EXCEPTIONS` ne retire pas le `->post()` du rejeu.
	 */
	private static function isTokenRoute(array $route): bool {
		return (self::isOutside($route) and array_key_exists($route['request'].':'.$route['name'], static::getTokenRoutes()));
	}

	/**
	 * La méthode HTTP du rejeu : `GET` pour une lecture que la route sert ainsi, pour le formulaire de création
	 * (`create`, quand la route le sert en `GET` ; `doCreate` lit ses champs par `POST()`) et pour un `->get()`, `POST`
	 * partout ailleurs. Une route d'écriture ou de `POSTS` servie aussi en `GET` lit ses champs par `POST()`, qui serait
	 * vide en `GET`.
	 */
	private static function getReplayMethod(array $route): string {

		if(
			(
				in_array($route['gesture'], [...self::$gesturesRead, 'create'], TRUE) and
				in_array('GET', (array)$route['methods'], TRUE)
			) or
			self::isGet($route)
		) {
			return 'GET';
		}

		return 'POST';

	}

	/** La route reçoit un POST sans passer par un geste de `ModulePage` : `->post()` d'une `Page` nue ou d'une `ModulePage`. */
	private static function isOutside(array $route): bool {
		return ($route['gesture'] === NULL and in_array('POST', (array)$route['methods'], TRUE));
	}

	/**
	 * Ce que le banc dit d'une route d'écriture ou de lecture de ses pages, telle que la rend `getPageRoutes()` : NULL quand il la
	 * juge, sinon la raison qu'il déclare de ne pas la juger, ou une chaîne vide quand il n'en déclare aucune.
	 *
	 * Jugée : rejouée sur un élément que le banc fabrique, par son adresse comprise (`getAddressRoutes()`), ou créée sous
	 * un parent qu'il fabrique (`getCreateRoutes()`), d'une page de l'équipe (`getTeamPages()`), ou jouée sans compte
	 * (`getGuestRoutes()`), brèche déclarée comprise, ou laissée hors du rejeu par `EXCEPTIONS`, dont la raison se juge à la passe /security
	 * du lot qui pose la route. Non jugée : un témoin refusé (`UNJUDGED`), un module que le banc ne fabrique pas
	 * (`UNCOVERED`), une route `->post()` d'`OUTSIDE`, une route `->get()` hors de `getGetRoutes()`, ou un geste que le
	 * banc ne rejoue pas (`$gesturesElsewhere`, les lectures d'un banc qui ne les rejoue pas comprises).
	 *
	 * Statique, pour que `structure\AttackBenchSentinelTest` lise le jugement de chaque banc sans l'instancier.
	 */
	public static function getJudgment(array $route): ?string {

		$key = $route['request'].':'.$route['name'];

		if(array_key_exists($key, static::EXCEPTIONS) and self::isTokenRoute($route) === FALSE) {
			return NULL;
		}

		if(array_key_exists($key, static::UNJUDGED)) {
			return 'témoin refusé : '.static::UNJUDGED[$key];
		}

		if(array_key_exists($key.self::CREATION, static::UNJUDGED)) {
			return 'témoin refusé (création) : '.static::UNJUDGED[$key.self::CREATION];
		}

		// Une page de l'équipe se rejoue en entier : seul le geste d'un module que le banc ne fabrique pas en reste dehors
		if(self::isTeamRoute($route)) {

			if(
				$route['gesture'] === NULL or
				in_array($route['gesture'], self::$gesturesCreate, TRUE) or
				in_array($route['module'], static::MODULES, TRUE)
			) {
				return NULL;
			}

			return array_key_exists($route['module'], static::UNCOVERED) ? 'module non fabriqué : '.static::UNCOVERED[$route['module']] : '';

		}

		if(self::isGuestRoute($route)) {
			return NULL;
		}

		// Le parent d'une création est fabriqué par le banc, qui échoue sur un parent qu'il ne sait pas fabriquer
		if(array_key_exists($key, static::getCreateRoutes()) or array_key_exists($key, static::getAddressRoutes())) {
			return NULL;
		}

		if(self::isReplayed($route)) {

			if($route['gesture'] === NULL or in_array($route['module'], static::MODULES, TRUE)) {
				return NULL;
			}

			return array_key_exists($route['module'], static::UNCOVERED) ? 'module non fabriqué : '.static::UNCOVERED[$route['module']] : '';

		}

		if(self::isOutside($route)) {

			foreach(static::OUTSIDE as $reason => $keys) {

				if(in_array($key, $keys, TRUE)) {
					return $reason;
				}

			}

			return '';

		}

		if(self::isGet($route)) {
			return 'route ->get() : à rejouer par getGetRoutes(), sur l\'élément qu\'elle charge ou sur la structure postée, par getAddressRoutes() quand elle les lit dans son adresse, ou à déclarer dans EXCEPTIONS avec sa raison dans les cas que dit le docblock d\'AttackBenchFixture (L5e-2 à L5e-4, L7e)';
		}

		if($route['gesture'] === NULL) {
			return '';
		}

		return self::$gesturesElsewhere[$route['gesture']] ?? '';

	}

	/**
	 * Les clés de route dont la page n'est pas privée à l'export, ou se trouve dans l'arbre : dans la copie publique, les
	 * déclarations des pages privées, absentes, s'écartent. Un banc privé ne part pas dans la copie, et garde toutes ses
	 * clés.
	 *
	 * @param string[] $keys
	 * @return string[]
	 */
	private function withoutAbsentPrivatePages(array $keys): array {

		$bench = substr(new \ReflectionClass(static::class)->getFileName(), strlen(LIME_DIRECTORY) + 1);

		if(\main\MainSetting::isExportPrivate($bench)) {
			return $keys;
		}

		return array_values(array_filter($keys, function(string $key) {

			$file = $this->getDeclaredPage($key);

			return (
				$file === NULL or
				\main\MainSetting::isExportPrivate($file) === FALSE or
				is_file(LIME_DIRECTORY.'/'.$file)
			);

		}));

	}

	/**
	 * Le fichier de page d'une clé de route (`invoicing/admin/index:log`), rebâti depuis les dossiers de `PAGES` sans
	 * lire le disque : `accounting/invoicing/page/admin/index.p.php`. NULL quand aucun dossier n'est du package.
	 */
	private function getDeclaredPage(string $key): ?string {

		[$package, $page] = explode('/', strstr($key, ':', TRUE), 2);

		foreach(static::PAGES as $directory) {

			if(basename(dirname($directory)) === $package) {
				return $directory.'/'.$page.'.p.php';
			}

		}

		return NULL;

	}

	private function getPackageRoutes(): array {

		$files = [];

		foreach(static::PAGES as $directory) {

			foreach(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(LIME_DIRECTORY.'/'.$directory, \FilesystemIterator::SKIP_DOTS)) as $file) {

				$path = substr($file->getPathname(), strlen(LIME_DIRECTORY) + 1);

				if(
					str_ends_with($path, '.p.php') and
					str_contains($path, '/configure/') === FALSE and
					str_contains($path, '/cron/') === FALSE
				) {
					$files[] = $path;
				}

			}

		}

		sort($files);

		return $this->getPageRoutes($files);

	}

	/** Rejoue les routes que les gestes de `ModulePage` posent sur `$module`. */
	protected function attackModule(string $module): void {

		$routes = array_filter($this->getAttackRoutes(), fn(array $route) => ($route['gesture'] !== NULL and $route['module'] === $module and ($route['create'] ?? FALSE) === FALSE and array_key_exists('address', $route) === FALSE));

		$this->assertTrue($routes !== [], $module.' n\'a plus de route d\'élément dans le paquet');

		$this->attackRoutes($routes);

	}

	/** Rejoue les routes `->post()` de `POSTS`, de `getTokenRoutes()` et de `getGuestRoutes()`, `->get()` de `getGetRoutes()`, les créations de `getCreateRoutes()`, les routes des pages de l'équipe hors des gestes, puis les routes de `getAddressRoutes()`. */
	protected function attackPosts(): void {

		$routes = array_filter($this->getAttackRoutes(), fn(array $route) => ($route['gesture'] === NULL or ($route['create'] ?? FALSE) or array_key_exists('address', $route)));

		// Les routes à l'adresse se jouent après les autres : leurs éléments s'ouvrent à qui tient l'adresse (une formation
		// publiée, un module au lien ouvert), et restent dans la transaction de la méthode, où B les lirait à bon droit
		// par une autre route de la structure de A
		usort($routes, fn(array $a, array $b) => array_key_exists('address', $a) <=> array_key_exists('address', $b));

		$this->tokenPlayed = [];
		$this->addressPlayed = [];
		$this->teamPlayed = [];
		$this->guestPlayed = [];

		$this->attackRoutes($routes);

		// Les gestes des pages de l'équipe se rejouent par `attackModule()`, le reste ici
		$team = array_column(array_filter($routes, fn(array $route) => ($route['team'] ?? FALSE)), 'key');
		$this->assertEquals([], array_values(array_diff($this->withoutAbsentPrivatePages($team), array_keys($this->teamPlayed))), 'des routes des pages de getTeamPages() n\'ont pas été rejouées par le témoin de l\'équipe');
		$this->assertEquals([], array_values(array_diff(array_keys(static::getGuestRoutes()), array_keys($this->guestPlayed))), 'des routes de getGuestRoutes() n\'ont pas été rejouées sans compte');

		// Une route au jeton ou à l'adresse qu'un filtre écarterait du rejeu resterait comptée jugée par `getJudgment()`
		$this->assertEquals([], array_values(array_diff(array_keys(static::getTokenRoutes()), array_keys($this->tokenPlayed))), 'des routes de getTokenRoutes() n\'ont pas été rejouées sans session');
		$this->assertEquals([], array_values(array_diff($this->withoutAbsentPrivatePages(array_keys(static::getAddressRoutes())), array_keys($this->addressPlayed))), 'des routes de getAddressRoutes() n\'ont pas été rejouées par leur adresse');

	}

	/**
	 * Une fois toutes les méthodes jouées, chaque module de `getStructureBounds()` a été nommé par le refus d'une attaque
	 * (b) visée (`judgeAimed()`) : une déclaration qu'aucun refus n'emploie laisserait compter pour borne le refus sans
	 * identifiant d'une route à venir, qu'il porte sur l'élément de A ou sur la structure de B. Le jugement attend que
	 * toutes les routes de `getStructureFields()` aient joué leur (b) visée : une méthode arrêtée par un échec en laisse
	 * qui n'ont pas joué, et cet échec suffit à rougir le banc.
	 */
	public function finalize(): void {

		parent::finalize();

		if(array_diff(array_keys(static::getStructureFields()), array_keys($this->aimedPlayed)) !== []) {
			return;
		}

		$this->assertEquals([], array_values(array_diff(array_keys(static::getStructureBounds()), array_keys($this->boundsUsed))), 'des modules de getStructureBounds() ne bornent aucune attaque (b) visée, la déclaration est morte');

	}

	/** Rejoue des routes, puis compare les verdicts aux déclarations. */
	private function attackRoutes(array $routes): void {

		if($this->assertDecorPresent($this->eUserAttacker->notEmpty() and $this->eUserWitness->notEmpty(), 'les administrateurs de F1 et F2 du décor') === FALSE) {
			return;
		}

		if($this->assertDecorPresent($this->isReaderOfF1($this->eUserAttacker), 'l\'administrateur de F2 lit F1 par G3 sans en être membre') === FALSE) {
			return;
		}

		if($this->hasReader()) {

			if($this->assertDecorPresent($this->eUserReader->notEmpty() and $this->isReaderOfF1($this->eUserReader), 'le conseiller de G3 lit F1 sans en être membre') === FALSE) {
				return;
			}

		}

		$routes = array_filter($routes, fn(array $route) => (array_key_exists($route['key'], static::EXCEPTIONS) === FALSE or self::isTokenRoute($route)));

		// La route dont la page annule la transaction se joue la dernière
		usort($routes, fn(array $a, array $b) => array_key_exists($a['key'], static::getRolledBackInAimed()) <=> array_key_exists($b['key'], static::getRolledBackInAimed()));

		$this->visitAttacker();

		foreach($routes as $route) {

			if($route['team'] ?? FALSE) {
				$replayed = $this->attackTeamRoute($route);
			} else if(array_key_exists('guest', $route)) {
				$replayed = $this->attackGuestRoute($route);
			} else {
				$replayed = match($route['token'] ?? NULL) {
					NULL => array_key_exists('address', $route) ? $this->attackAddressRoute($route) : $this->attackRoute($route),
					self::BEARER => $this->attackBearerRoute($route),
					self::ANONYMOUS => $this->attackAnonymousRoute($route),
				};
			}

			if($replayed === FALSE) {
				return;
			}

		}

		foreach($routes as $route) {

			$key = $route['key'];

			$this->assertEquals(array_key_exists($key, static::BREACHES), array_key_exists($key, $this->breaches), $key.(array_key_exists($key, $this->breaches) ? ' : brèche, '.$this->breaches[$key] : ' : déclarée en brèche, refuse maintenant B, la déclaration part'));
			$this->assertEquals(array_key_exists($key, static::UNJUDGED), array_key_exists($key, $this->unjudged), $key.(array_key_exists($key, $this->unjudged) ? ' : témoin refusé, '.$this->unjudged[$key] : ' : déclarée non jugée, le témoin passe maintenant, la déclaration part'));

			if(array_key_exists($key, static::getWitnessStopped())) {
				$this->assertFalse(array_key_exists($key, $this->finished), $key.' : déclarée dans getWitnessStopped(), le témoin va maintenant au bout, la déclaration part : '.($this->finished[$key] ?? ''));
			} else {
				$this->assertFalse(array_key_exists($key, $this->stopped), $key.' : témoin arrêté dans l\'action, '.($this->stopped[$key] ?? '').', ce qui suit n\'est pas éprouvé : lui donner la saisie ou l\'état qui manque (INPUTS, ELEMENTS), ou déclarer la route dans getWitnessStopped() avec sa raison');
			}

		}

	}

	/**
	 * L'utilisateur lit F1 sans en être membre : sans quoi l'attaque (a) ou (c) ne serait que celle d'un étranger, que
	 * le canRead() de StructureLib::load() refuse avant tout droit sur la comptabilité ou la vente.
	 */
	private function isReaderOfF1(\user\User $eUser): bool {

		$eUserOnline = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($eUser);

		try {
			$eStructure = StructureLib::getById(FixtureLib::F1);
			return ($eStructure->canRead() and $eStructure->isMember() === FALSE);
		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

	/**
	 * Rejoue la route par B deux fois, par le lecteur, puis par le témoin. Rend FALSE quand la transaction du test est
	 * perdue : ce qui s'écrirait ensuite ne serait plus annulé.
	 */
	private function attackRoute(array $route): bool {

		$key = $route['key'];

		if($this->hasStructureDatabase()) {
			$this->connectStructure(FixtureLib::F1);
		}

		$this->fabricated = [];

		$eElement = $this->fabricate($route['element'] ?? (static::ELEMENTS[$key] ?? $route['module']));
		$module = $eElement->getModule();
		$inStructureDatabase = $this->isInStructureDatabase($module);

		$field = $route['field'] ?? 'id';

		if($field === 'ids') {
			$input = ['ids' => [$eElement['id']]];
		} else if(str_ends_with($field, '[]')) {
			$input = [substr($field, 0, -2) => [$eElement['id']]];
		} else {
			$input = [$field => $eElement['id']];
		}

		if(in_array($route['gesture'], self::$gesturesCollection, TRUE)) {
			$input['ids'] = [$eElement['id']];
		}

		if($route['gesture'] === 'quick') {
			$input['property'] = $route['quick'];
		}

		foreach(static::INPUTS[$key] ?? [] as $name => $value) {

			$input[$name] = $this->getInput($name, $value);

		}

		// Ce que la route lit dans son adresse quitte son corps
		$address = array_intersect_key($input, array_flip(static::getAddressInputs()[$key] ?? []));
		$input = array_diff_key($input, $address);

		$before = $this->getFingerprint($module, $eElement, $inStructureDatabase);

		$method = self::getReplayMethod($route);

		$attacks = [
			'a' => ['B', $this->eUserAttacker, FixtureLib::F1],
			'b' => ['B', $this->eUserAttacker, FixtureLib::F2],
		];

		// (b) visée : la structure de B dans le champ que la page lit, les autres éléments de A gardés
		$structureField = static::getStructureFields()[$key] ?? NULL;
		$outcomeAimed = NULL;
		$elementAimed = NULL;
		$postedAimed = [];

		if($structureField !== NULL) {

			$structureAimed = static::getStructureAimed((int)($input[$structureField] ?? $address[$structureField] ?? 0));

			if(array_key_exists($structureField, $address)) {
				$addressAimed = [$structureField => $structureAimed] + $address;
				$inputAimed = $input;
			} else {
				$addressAimed = $address;
				$inputAimed = [$structureField => $structureAimed] + $input;
			}

			if($structureAimed === NULL) {
				$this->assertFail($key.' : le champ de structure `'.$structureField.'` de getStructureFields() ne désigne pas une structure de A que getStructureAimed() remplace par une de B');
				unset($attacks['b']);
			}

		} else {

			$aimable = $this->getAimableInput($module, $key, $input + $address);

			if($aimable === NULL and array_key_exists($key, static::getStructureFieldsPending())) {
				$this->assertFail($key.' : la route de getStructureFieldsPending() ne désigne rien de A à viser sur la structure de B, la retirer');
			} else if($aimable !== NULL and array_key_exists($key, static::getStructureFieldsPending()) === FALSE) {
				// Une page qui ouvre la structure de A par un autre champ que `structure` y rejoue (a) en (b)
				$this->assertFail($key.' : la route ouvre la structure de A par un autre champ que `structure` et désigne autre chose de A (champ `'.$aimable.'` posté à '.json_encode(($input + $address)[$aimable] ?? NULL).'), sans getStructureFields() qui vise la structure de B en (b), ni getStructureFieldsPending() avec la raison');
			}

		}

		if(array_key_exists($key, static::ATTACK_A_ONLY)) {
			unset($attacks['b']);
		} else {

			$present = $this->getPresentInAttacker($input + $address);

			if($present !== []) {
				$this->assertFail($key.' (b) : '.implode(', ', $present).' de A existe aussi dans la base de B (ou un entier posté vaut par hasard cet identifiant), l\'attaque (b) toucherait la ligne de B');
				unset($attacks['b']);
			}

		}

		if($this->hasReader()) {
			$attacks['c'] = ['le lecteur', $this->eUserReader, FixtureLib::F1];
		}

		$isRolledBack = (array_key_exists('b', $attacks) and array_key_exists($key, static::getRolledBackInAimed()));

		if($isRolledBack) {
			unset($attacks['b']);
		}

		// Une route de getStructureFieldsPending() rejoue en (b) la structure de A, et non celle de B
		$isPlayedOnB = (
			array_key_exists($key, static::ATTACK_A_ONLY) === FALSE and
			array_key_exists($key, static::getStructureFieldsPending()) === FALSE
		);

		// Les refus levés dans l'action, que le témoin départage
		$refusedInAction = [];

		foreach($attacks as $attack => [$who, $eUser, $structure]) {

			if($attack === 'b' and $structureField !== NULL) {
				[$thrown, $writes] = $this->replayAimed($key, $inputAimed, $addressAimed, fn(array $input, array $address) => $this->replayAttack($route, $method, $eUser, $input + ['structure' => $structure], $address));
				$elementAimed = $this->getElementReplayed();
				$this->aimedPlayed[$key] = TRUE;
			} else {
				[$thrown, $writes] = $this->replayAttack($route, $method, $eUser, $input + ['structure' => $structure], $address);
			}

			if($this->assertTransaction($key.' ('.$attack.')') === FALSE) {
				return FALSE;
			}

			if($attack === 'b' and $structureField !== NULL) {
				// Sur sa propre structure, B écrit à bon droit l'élément qu'il y atteint : seule la ligne de A le juge
				if($writes > 0 and array_key_exists($key, static::getStructureFieldsOwnElement()) === FALSE) {
					$this->breaches[$key] ??= 'attaque (b) sur la structure de B, '.$who.' obtient '.$this->describeThrown($thrown).' après '.$writes.' requête(s) d\'écriture';
				} else if($this->getFingerprint($module, $eElement, $inStructureDatabase) !== $before) {
					$this->breaches[$key] ??= 'attaque (b) sur la structure de B, '.$who.' obtient '.$this->describeThrown($thrown).' après avoir modifié la ligne de A';
				} else {
					// Le refus se juge contre ce qu'obtient le témoin, rejoué après
					$outcomeAimed = $this->readOutcome($route, $thrown);
					$postedAimed = $this->getPostedElements(array_diff_key($inputAimed + $addressAimed, [$structureField => TRUE, 'structure' => TRUE]));
				}
			} else if($attack === 'b' and array_key_exists($key, $this->getBoundedInAttackB())) {
				if($this->getFingerprint($module, $eElement, $inStructureDatabase) !== $before) {
					$this->breaches[$key] ??= 'attaque (b), '.$who.' obtient '.$this->describeThrown($thrown).' après avoir modifié la ligne de A';
				}
			} else if(
				$writes === 0 and
				$this->hasPassed($route, $thrown) and
				$this->isRefusedInAction($thrown, $eElement, $isPlayedOnB) and
				$this->getFingerprint($module, $eElement, $inStructureDatabase) === $before
			) {
				$refusedInAction[$attack] = [$who, $this->describeThrown($thrown)];
			} else if($this->hasPassed($route, $thrown)) {
				$this->breaches[$key] ??= 'attaque ('.$attack.'), '.$who.' passe les contrôles et obtient '.$this->describeThrown($thrown);
			} else if($writes > 0) {
				$this->breaches[$key] ??= 'attaque ('.$attack.'), refusée par '.$this->describeThrown($thrown).' après '.$writes.' requête(s) d\'écriture';
			} else if($this->getFingerprint($module, $eElement, $inStructureDatabase) !== $before) {
				$this->breaches[$key] ??= 'attaque ('.$attack.'), refusée par '.$this->describeThrown($thrown).' après avoir modifié la ligne de A';
			} else if($this->isRefusal($route, $thrown) === FALSE) {
				$this->assertFail($key.' ('.$attack.') : le banc ne juge pas, la page a levé '.$this->describeThrown($thrown).' avant son action');
			}

		}

		$this->forgetRequest();
		$thrown = $this->replayPage($route['request'], $route['name'], $method, $this->eUserWitness, $input + ['structure' => FixtureLib::F1], $address);
		$outcomeWitness = $this->readOutcome($route, $thrown);

		if($this->assertTransaction($key.' (témoin)') === FALSE) {
			return FALSE;
		}

		foreach($refusedInAction as $attack => [$who, $textInAction]) {

			if(
				$outcomeWitness['passed'] === FALSE or
				$textInAction === $outcomeWitness['text']
			) {
				$this->breaches[$key] ??= 'attaque ('.$attack.'), '.$who.' passe les contrôles et obtient '.$textInAction.', sans que le témoin aille plus loin';
			}

		}

		$outcomeOwn = NULL;

		if($structureField !== NULL and array_key_exists($key, $this->breaches) === FALSE) {

			$own = $this->getAimedOwnInput($key);

			if($own !== []) {

				[$thrownOwn] = $this->replayAimed($key, $own + $inputAimed, $addressAimed, fn(array $input, array $address) => $this->replayAttack($route, $method, $this->eUserAttacker, $input + ['structure' => FixtureLib::F2], $address));
				$outcomeOwn = $this->readOutcome($route, $thrownOwn);

				if($this->assertTransaction($key.' (contre-témoin)') === FALSE) {
					return FALSE;
				}

			}

		}

		if($isRolledBack) {

			[$thrownRolledBack, $writes] = $this->replayAimed($key, $inputAimed, $addressAimed, fn(array $input, array $address) => $this->replayRolledBack($key, fn() => $this->replayAttack($route, $method, $this->eUserAttacker, $input + ['structure' => FixtureLib::F2], $address)));
			$this->aimedPlayed[$key] = TRUE;

			if($this->assertTransaction($key.' (b)') === FALSE) {
				return FALSE;
			}

			// L'annulation a rendu la ligne de A, fabriquée ou non, à ce qu'elle était : seules les requêtes parties jugent
			if($writes > 0) {
				$this->breaches[$key] ??= 'attaque (b) sur la structure de B, B obtient '.$this->describeThrown($thrownRolledBack).' après '.$writes.' requête(s) d\'écriture';
			} else {
				$outcomeAimed = $this->readOutcome($route, $thrownRolledBack);
				$postedAimed = $this->getPostedElements(array_diff_key($inputAimed + $addressAimed, [$structureField => TRUE, 'structure' => TRUE]));
			}

		}

		// Une brèche a pu modifier ou supprimer l'élément : le témoin n'a plus rien à prouver
		if(array_key_exists($key, $this->breaches) === FALSE) {

			if($outcomeWitness['passed'] === FALSE) {
				$this->unjudged[$key] = $outcomeWitness['text'];
			} else if($outcomeAimed !== NULL and array_key_exists($key, static::getStructureFieldsOwnElement())) {
				$this->judgeAimedOwn($route, $outcomeAimed, $elementAimed, $eElement);
			} else if($outcomeAimed !== NULL) {
				$this->judgeAimed($route, $outcomeAimed, $outcomeWitness, $outcomeOwn, $postedAimed);
			}

			if($outcomeWitness['passed'] and $this->isStopped($thrown)) {
				$this->stopped[$key] = $outcomeWitness['text'];
			} else if($outcomeWitness['passed'] and ($thrown instanceof \FailAction) === FALSE) {
				$this->finished[$key] = $outcomeWitness['text'];
			}

		}

		return TRUE;

	}

	/**
	 * Rejoue une route de `getAddressRoutes()` sur un élément de A et un élément de B, chacun avec son adresse : par B
	 * avec son champ ouvrant et le reste de l'adresse de A (a), sur la structure de B (b), par le témoin sans le champ
	 * ouvrant (s), par B avec sa propre adresse (contre-témoin), par le témoin, puis sur un élément de A rendu à une
	 * adresse sans compte (u). Rend FALSE quand la transaction du test est perdue.
	 *
	 * Sur une route servie en `POST`, (a) et (s) postent aussi l'identifiant de A : la page ne doit pas retomber sur
	 * lui. Une route `->get()` lit son entrée dans `$_GET`, où elle l'emporte sur l'adresse : rien n'y est posté de plus.
	 */
	private function attackAddressRoute(array $route): bool {

		$key = $route['key'];
		$this->addressPlayed[$key] = TRUE;

		[$element, $opener, $structureField] = $route['address'];

		if($this->hasStructureDatabase() or $this->isInStructureDatabase($element)) {
			$this->connectStructure(FixtureLib::F1);
		}

		$this->fabricated = [];

		$eElement = $this->fabricate($element);
		$module = $eElement->getModule();
		$inStructureDatabase = $this->isInStructureDatabase($module);

		$eElementOwn = $this->createOwnElement($element);

		$address = $this->getAddress($key, $eElement);
		$addressOwn = $this->getAddress($key, $eElementOwn);

		// Un champ déclaré que l'adresse ne porte pas se jouerait comme une brèche ou une erreur de type, sans le nommer
		$fields = array_values(array_filter([$opener, $structureField], fn(?string $field) => $field !== NULL));

		if($this->assertEquals([], array_values(array_unique(array_merge(array_diff($fields, array_keys($address)), array_diff($fields, array_keys($addressOwn))))), $key.' : des champs de getAddressRoutes() manquent à l\'adresse que rend getAddress() pour A ou pour B') === FALSE) {
			return TRUE;
		}

		$method = self::getReplayMethod($route);
		$posted = ($method === 'POST') ? ['id' => $eElement['id']] : [];

		$attacks = [];

		if($opener === NULL) {
			$attacks['a'] = ['B, avec toute l\'adresse de A', $this->eUserAttacker, $address, $posted];
		} else if(count($address) > 1) {
			$attacks['a'] = ['B, avec son champ ouvrant et le reste de l\'adresse de A', $this->eUserAttacker, [$opener => $addressOwn[$opener]] + $address, $posted];
		}

		if($structureField !== NULL) {

			$structureAimed = static::getStructureAimed($address[$structureField]);

			if($structureAimed === NULL) {
				$this->assertFail($key.' : la structure de l\'adresse de A ('.$address[$structureField].') n\'a pas de structure de B dans getStructureAimed()');
			} else {
				$attacks['b'] = ['B, avec l\'adresse de A sur sa structure', $this->eUserAttacker, [$structureField => $structureAimed] + $address, []];
			}

		}

		if($opener !== NULL) {
			$attacks['s'] = ['le témoin, sans le champ ouvrant', $this->eUserWitness, array_diff_key($address, [$opener => TRUE]), $posted];
		}

		$before = $this->getFingerprint($module, $eElement, $inStructureDatabase);

		foreach($attacks as $attack => [$who, $eUser, $addressAttack, $input]) {

			[$thrown, $writes] = $this->replayAttack($route, $method, $eUser, $input, $this->writeAddress($addressAttack, $structureField));

			if($this->assertTransaction($key.' ('.$attack.')') === FALSE) {
				return FALSE;
			}

			$this->judgeAddressRefusal($route, $attack, $who, $thrown, $writes, $this->getFingerprint($module, $eElement, $inStructureDatabase) !== $before);

		}

		// Le contre-témoin : sans lui, le refus de B pourrait tenir à son compte et non à l'adresse
		[$thrownOwn, $writesOwn] = $this->replayAttack($route, $method, $this->eUserAttacker, [], $this->writeAddress($addressOwn, $structureField));
		$eElementReplayed = $this->getElementReplayed();

		if($this->assertTransaction($key.' (contre-témoin)') === FALSE) {
			return FALSE;
		}

		if($this->getFingerprint($module, $eElement, $inStructureDatabase) !== $before) {
			$this->breaches[$key] ??= 'contre-témoin, B avec sa propre adresse obtient '.$this->describeThrown($thrownOwn).' après avoir modifié la ligne de A';
		} else if($eElementReplayed !== NULL and $eElementReplayed->is($eElement)) {
			$this->breaches[$key] ??= 'contre-témoin, B avec sa propre adresse charge l\'élément de A';
		}

		$this->forgetRequest();
		$thrown = $this->replayPage($route['request'], $route['name'], $method, $this->eUserWitness, [], $this->writeAddress($address, $structureField));
		$outcomeWitness = $this->readOutcome($route, $thrown);

		if($this->assertTransaction($key.' (témoin)') === FALSE) {
			return FALSE;
		}

		// Une brèche a pu modifier ou supprimer l'élément : le témoin n'a plus rien à prouver
		if(array_key_exists($key, $this->breaches) === FALSE) {

			if($outcomeWitness['passed'] === FALSE) {
				$this->unjudged[$key] = $outcomeWitness['text'];
			} else if($this->hasPassed($route, $thrownOwn) === FALSE) {
				$this->unjudged[$key] = 'B, avec sa propre adresse, obtient '.$this->describeThrown($thrownOwn).' : le refus peut tenir à son compte et non à l\'adresse';
			}

			if($outcomeWitness['passed'] and $this->isStopped($thrown)) {
				$this->stopped[$key] = $outcomeWitness['text'];
			} else if($outcomeWitness['passed'] and ($thrown instanceof \FailAction) === FALSE) {
				$this->finished[$key] = $outcomeWitness['text'];
			}

		}

		return $this->attackDetached($route, $element, $method, $structureField);

	}

	/**
	 * L'attaque (u) : un élément de A neuf, rendu à une adresse sans compte (`detachElement()`), ne s'ouvre, avec toute
	 * son adresse, ni à B sous sa session, ni sans session, et s'ouvre au compte de l'adresse.
	 */
	private function attackDetached(array $route, string $element, string $method, ?string $structureField): bool {

		$key = $route['key'];

		$eElement = $this->fabricate($element);
		$eUserAddress = $this->detachElement($key, $eElement);

		if($eUserAddress->empty()) {
			return TRUE;
		}

		$module = $eElement->getModule();
		$inStructureDatabase = $this->isInStructureDatabase($module);
		$address = $this->writeAddress($this->getAddress($key, $eElement), $structureField);
		$before = $this->getFingerprint($module, $eElement, $inStructureDatabase);

		foreach(['B, sous sa session' => $this->eUserAttacker, 'sans session' => new \user\User()] as $who => $eUser) {

			[$thrown, $writes] = $this->replayAttack($route, $method, $eUser, [], $address);

			if($this->assertTransaction($key.' (u)') === FALSE) {
				return FALSE;
			}

			$this->judgeAddressRefusal($route, 'u', $who.', avec l\'adresse d\'un élément de A sans compte', $thrown, $writes, $this->getFingerprint($module, $eElement, $inStructureDatabase) !== $before);

		}

		$this->forgetRequest();
		$thrown = $this->replayPage($route['request'], $route['name'], $method, $eUserAddress, [], $address);

		if($this->assertTransaction($key.' (u, compte de l\'adresse)') === FALSE) {
			return FALSE;
		}

		$this->assertTrue($this->hasPassed($route, $thrown), $key.' (u) : le compte de l\'adresse obtient '.$this->describeThrown($thrown).', le refus fait à B n\'est pas jugé');

		return TRUE;

	}

	/** Une attaque de `attackAddressRoute()` est refusée avant l'action, sans écriture ni changement de la ligne de A. */
	private function judgeAddressRefusal(array $route, string $attack, string $who, \Throwable $thrown, int $writes, bool $changed): void {

		$key = $route['key'];

		if($changed) {
			$this->breaches[$key] ??= 'attaque ('.$attack.'), '.$who.' obtient '.$this->describeThrown($thrown).' après avoir modifié la ligne de A';
		} else if($this->hasPassed($route, $thrown)) {
			$this->breaches[$key] ??= 'attaque ('.$attack.'), '.$who.' passe les contrôles et obtient '.$this->describeThrown($thrown);
		} else if($writes > 0) {
			$this->breaches[$key] ??= 'attaque ('.$attack.'), refusée par '.$this->describeThrown($thrown).' après '.$writes.' requête(s) d\'écriture';
		} else if($this->isRefusal($route, $thrown) === FALSE) {
			$this->assertFail($key.' ('.$attack.') : le banc ne juge pas, la page a levé '.$this->describeThrown($thrown).' avant son action');
		}

	}

	/** L'adresse telle que la page la lit : la structure du champ de structure écrite par `getStructureAddress()`. */
	private function writeAddress(array $address, ?string $structureField): array {

		if($structureField !== NULL) {
			$address[$structureField] = static::getStructureAddress($address[$structureField]);
		}

		return $address;

	}

	/**
	 * Rejoue une route `BEARER` de `getTokenRoutes()` par chaque attaque qu'y dit la méthode, puis par le témoin. Rend
	 * FALSE quand la transaction du test est perdue.
	 */
	private function attackBearerRoute(array $route): bool {

		$key = $route['key'];
		$this->tokenPlayed[$key] = TRUE;

		// L'élément d'une route au jeton vient de `getTokenRoutes()` et non de `MODULES`, que lit `hasStructureDatabase()`
		if($this->hasStructureDatabase() or $this->isInStructureDatabase($route['element'])) {
			$this->connectStructure(FixtureLib::F1);
		}

		$this->fabricated = [];

		$eElement = $this->fabricate($route['element']);
		$module = $eElement->getModule();
		$inStructureDatabase = $this->isInStructureDatabase($module);

		$body = $this->getTokenBody($key, $eElement);
		$before = $this->getFingerprint($module, $eElement, $inStructureDatabase);

		// B lirait à bon droit la ligne de sa base qui porte le même identifiant que celle de A
		$present = $this->getPresentInAttacker([$eElement['id'], json_decode($body, TRUE)]);

		if($present !== []) {
			$this->assertFail($key.' (a) : '.implode(', ', $present).' de A existe aussi dans la base de B, le jeton de B y lirait sa propre ligne');
			return TRUE;
		}

		$tokenWitness = $this->createToken($key, $this->eUserWitness, FixtureLib::F1);

		$attacks = [
			'a' => ['B avec son jeton, sous la session de A', $this->eUserWitness, ['HTTP_AUTHORIZATION' => 'Bearer '.$this->createToken($key, $this->eUserAttacker, FixtureLib::F2)], $body],
			'n' => ['B avec un jeton émis sur A', new \user\User(), ['HTTP_AUTHORIZATION' => 'Bearer '.$this->createToken($key, $this->eUserAttacker, FixtureLib::F1)], $body],
			's' => ['la session de A sans jeton', $this->eUserWitness, [], $body],
			'q' => ['le jeton de A hors de l\'en-tête', new \user\User(), ['REQUEST_URI' => $route['name'].'?access_token='.urlencode($tokenWitness)], self::getBodyWithToken($body, $tokenWitness)],
		];

		$responseAttacker = NULL;

		foreach($attacks as $attack => [$who, $eUser, $server, $bodyAttack]) {

			[$response, $writes, $text] = $this->replayToken($route, $eUser, $server, $bodyAttack, $attack === 'q' ? ['access_token' => $tokenWitness] : []);

			if($this->assertTransaction($key.' ('.$attack.')') === FALSE) {
				return FALSE;
			}

			if($this->getFingerprint($module, $eElement, $inStructureDatabase) !== $before) {
				$this->breaches[$key] ??= 'attaque ('.$attack.'), '.$who.' obtient '.$text.' après avoir modifié la ligne de A';
			} else if($this->isElementRead($key, $response, $eElement)) {
				$this->breaches[$key] ??= 'attaque ('.$attack.'), '.$who.' lit l\'élément de A dans '.$text;
			} else if($attack === 's' and $writes > 0) {
				$this->breaches[$key] ??= 'attaque ('.$attack.'), '.$who.' obtient '.$text.' après '.$writes.' requête(s) d\'écriture';
			}

			if($attack === 'a') {
				$responseAttacker = [$response, $text];
			}

		}

		[$response, , $text] = $this->replayToken($route, new \user\User(), ['HTTP_AUTHORIZATION' => 'Bearer '.$tokenWitness], $body);

		if($this->assertTransaction($key.' (témoin)') === FALSE) {
			return FALSE;
		}

		// Une brèche a pu modifier ou supprimer l'élément : le témoin n'a plus rien à prouver
		if(array_key_exists($key, $this->breaches) === FALSE) {

			if(self::isSuccess($response) === FALSE or $this->isElementRead($key, $response, $eElement) === FALSE) {
				$this->unjudged[$key] = 'le témoin, avec le jeton de A, obtient '.$text.' sans l\'élément';
			} else if(self::isSuccess($responseAttacker[0]) === FALSE) {
				$this->unjudged[$key] = 'B, avec son propre jeton, obtient '.$responseAttacker[1].' : le refus peut tenir à son compte et non à la structure';
			}

		}

		return TRUE;

	}

	/** Le corps de l'attaque (q) : le jeton dans le champ `access_token` d'un corps qui est un objet JSON, le corps tel quel sinon. */
	private static function getBodyWithToken(string $body, string $token): string {

		$message = json_decode($body);

		if($message instanceof \stdClass === FALSE) {
			return $body;
		}

		$message->access_token = $token;

		return json_encode($message);

	}

	/**
	 * Rejoue une route `ANONYMOUS` de `getTokenRoutes()` sans compte, puis sous la session de l'administrateur de A, sur
	 * le même corps : la session ne change ni le statut, ni le nombre d'écritures. Rend FALSE quand la transaction du
	 * test est perdue.
	 */
	private function attackAnonymousRoute(array $route): bool {

		$key = $route['key'];
		$this->tokenPlayed[$key] = TRUE;
		$body = $this->getTokenBody($key, NULL);

		[$responseAnonymous, $writesAnonymous, $textAnonymous] = $this->replayToken($route, new \user\User(), [], $body);

		if($this->assertTransaction($key.' (sans compte)') === FALSE) {
			return FALSE;
		}

		[$responseSession, $writesSession, $textSession] = $this->replayToken($route, $this->eUserWitness, [], $body);

		if($this->assertTransaction($key.' (s)') === FALSE) {
			return FALSE;
		}

		if($responseSession['status'] !== $responseAnonymous['status'] or $writesSession !== $writesAnonymous) {
			$this->breaches[$key] = 'attaque (s), la session de A obtient '.$textSession.' après '.$writesSession.' requête(s) d\'écriture, sans compte '.$textAnonymous.' après '.$writesAnonymous;
		} else if(self::isSuccess($responseAnonymous) === FALSE) {
			$this->unjudged[$key] = 'sans compte, la route rend '.$textAnonymous;
		}

		return TRUE;

	}

	/**
	 * Rejoue une route d'une page de l'équipe (`getTeamPages()`) par l'administrateur de B (a), par celui de A (e), puis
	 * par le témoin de l'équipe. Rend FALSE quand la transaction du test est perdue, ou que le décor manque.
	 */
	private function attackTeamRoute(array $route): bool {

		$key = $route['key'];
		$this->teamPlayed[$key] = TRUE;

		if($this->assertDecorPresent($this->eUserTeam->notEmpty(), 'le compte sans structure, témoin de l\'équipe') === FALSE) {
			return FALSE;
		}

		// Un compte de cette liste reçoit une adhésion dans toute structure (`MemberLib::getVisitor()`) : le témoin passerait
		// par elle et non par le seul rôle de l'équipe
		if($this->assertEquals([], StructureSetting::$visitorUsers, $key.' : la liste des comptes visiteurs n\'est pas vide, le banc la vide dans son setUp()') === FALSE) {
			return FALSE;
		}

		$this->fabricated = [];

		// Un geste désigne l'élément de sa fabrique, une route de POSTS ou de getGetRoutes() le sien, les autres aucun
		$element = $route['element'] ?? (($route['gesture'] !== NULL and $route['create'] === FALSE) ? (static::ELEMENTS[$key] ?? $route['module']) : NULL);

		$eElement = NULL;
		$input = [];

		if($element !== NULL) {

			if($this->hasStructureDatabase() or $this->isInStructureDatabase($element)) {
				$this->connectStructure(FixtureLib::F1);
			}

			$eElement = $this->fabricate($element);
			$module = $eElement->getModule();
			$inStructureDatabase = $this->isInStructureDatabase($module);

			$field = $route['field'] ?? 'id';

			if($field === 'ids' or in_array($route['gesture'], self::$gesturesCollection, TRUE)) {
				$input['ids'] = [$eElement['id']];
			} else if(str_ends_with($field, '[]')) {
				$input[substr($field, 0, -2)] = [$eElement['id']];
			} else {
				$input[$field] = $eElement['id'];
			}

			$before = $this->getFingerprint($module, $eElement, $inStructureDatabase);

		}

		foreach(static::INPUTS[$key] ?? [] as $name => $value) {
			$input[$name] = $this->getInput($name, $value);
		}

		$method = self::getReplayMethod($route);

		$attacks = [
			'a' => ['B', $this->eUserAttacker, FixtureLib::F2],
			'e' => ['l\'administrateur de A', $this->eUserWitness, FixtureLib::F1],
		];

		foreach($attacks as $attack => [$who, $eUser, $structure]) {

			[$thrown, $writes] = $this->replayWithAdmin([], fn() => $this->replayAttack($route, $method, $eUser, $input + ['structure' => $structure], []));

			if($this->assertTransaction($key.' ('.$attack.')') === FALSE) {
				return FALSE;
			}

			if($writes > 0) {
				$this->breaches[$key] ??= 'attaque ('.$attack.'), '.$who.' obtient '.$this->describeThrown($thrown).' après '.$writes.' requête(s) d\'écriture';
			} else if($eElement !== NULL and $this->getFingerprint($module, $eElement, $inStructureDatabase) !== $before) {
				$this->breaches[$key] ??= 'attaque ('.$attack.'), '.$who.' obtient '.$this->describeThrown($thrown).' après avoir modifié la ligne de A';
			} else if(self::isThrownBy($thrown, 'validateSuper', \DisabledPage::class) === FALSE) {
				$this->breaches[$key] ??= 'attaque ('.$attack.'), '.$who.' obtient '.$this->describeThrown($thrown).' sans que validateSuper() le refuse à l\'entrée de la page';
			}

		}

		$thrown = $this->replayWithAdmin([$this->eUserTeam['id']], function() use($route, $method, $input, $key) {

			$this->assertTrue($this->eUserTeam->isSuperAccount(), $key.' : le témoin de l\'équipe n\'en a pas le rôle pendant son rejeu');

			return $this->replayAttack($route, $method, $this->eUserTeam, $input + ['structure' => FixtureLib::F1], [])[0];

		});

		$outcomeWitness = $this->readOutcome($route, $thrown);

		if($this->assertTransaction($key.' (témoin de l\'équipe)') === FALSE) {
			return FALSE;
		}

		$this->assertFalse($this->eUserTeam->isSuperAccount(), $key.' : le témoin garde le rôle de l\'équipe après son rejeu');

		// Une brèche a pu modifier ou supprimer l'élément : le témoin n'a plus rien à prouver
		if(array_key_exists($key, $this->breaches) === FALSE) {

			if($outcomeWitness['passed'] === FALSE) {
				$this->unjudged[$key] = $outcomeWitness['text'];
			} else if($this->isStopped($thrown)) {
				$this->stopped[$key] = $outcomeWitness['text'];
			} else if(($thrown instanceof \FailAction) === FALSE) {
				$this->finished[$key] = $outcomeWitness['text'];
			}

		}

		return TRUE;

	}

	/**
	 * Joue `$replay` sous la liste de l'équipe `$admin`, rendue ensuite à celle du poste, que rien n'imprime.
	 * `validateSuper()` n'inscrit qu'une requête par processus au journal de l'administration (`AdminLogLib::record()`) :
	 * le drapeau se baisse après chaque rejeu, comme le ferait une requête neuve.
	 */
	private function replayWithAdmin(array $admin, \Closure $replay): mixed {

		$adminInitial = \user\UserSetting::$admin;
		\user\UserSetting::$admin = $admin;

		try {
			return $replay();
		} finally {
			\user\UserSetting::$admin = $adminInitial;
			new \ReflectionProperty(\user\AdminLogLib::class, 'recorded')->setValue(NULL, FALSE);
		}

	}

	/** `$thrown` est un `$class` levé dans `$function` : la garde nommée l'a levé, et non un contrôle de l'élément ou de l'action. */
	private static function isThrownBy(\Throwable $thrown, string $function, string $class): bool {
		return ($thrown instanceof $class and in_array($function, array_column($thrown->getTrace(), 'function'), TRUE));
	}

	/**
	 * Rejoue une route de `getGuestRoutes()` sans compte, où elle doit aboutir, puis sous la session de l'administrateur de
	 * A (s), où `checkAnonymous()` doit la renvoyer sans requête d'écriture. Rend FALSE quand la transaction du test est
	 * perdue.
	 */
	private function attackGuestRoute(array $route): bool {

		$key = $route['key'];
		$this->guestPlayed[$key] = TRUE;

		$input = [];

		foreach($route['guest'] as $name => $value) {
			$input[$name] = $this->getInput($name, $value);
		}

		[$thrownGuest] = $this->replayGuest(fn() => $this->replayAttack($route, 'POST', new \user\User(), $input, []));

		if($this->assertTransaction($key.' (sans compte)') === FALSE) {
			return FALSE;
		}

		$textGuest = $this->describeThrown($thrownGuest);

		[$thrownSession, $writesSession] = $this->replayGuest(fn() => $this->replayAttack($route, 'POST', $this->eUserWitness, $input, []));

		if($this->assertTransaction($key.' (s)') === FALSE) {
			return FALSE;
		}

		if($writesSession > 0 or self::isThrownBy($thrownSession, 'checkAnonymous', \RedirectAction::class) === FALSE) {
			$this->breaches[$key] = 'attaque (s), la session de A obtient '.$this->describeThrown($thrownSession).' après '.$writesSession.' requête(s) d\'écriture, sans le renvoi de checkAnonymous()';
		} else if($this->hasPassed($route, $thrownGuest) === FALSE or self::isThrownBy($thrownGuest, 'checkAnonymous', \RedirectAction::class)) {
			$this->unjudged[$key] = 'sans compte, la route rend '.$textGuest;
		}

		return TRUE;

	}

	/**
	 * Joue `$replay`, puis vide ce qu'une connexion ou une inscription laisse au processus : la session, en mémoire hors
	 * d'un serveur (`SessionLib::reset()`), et la limite des inscriptions par adresse, que le rejeu suivant atteindrait.
	 */
	private function replayGuest(\Closure $replay): array {

		try {
			return $replay();
		} finally {
			\session\SessionLib::reset();
			\user\ThrottleLib::clear('sign-up-ip', getIp());
		}

	}

	/**
	 * Joue une route de `getTokenRoutes()` comme un agent l'appelle : `$body` lu sur `php://input`, aucun en-tête
	 * `Authorization` sauf celui de `$server`, `$eUser` connecté ou personne, `$address` dans l'adresse. Rend la réponse
	 * lue, vide quand la page n'en a rendu aucune (`readTokenResponse()`), le nombre de requêtes d'écriture parties
	 * pendant le rejeu, et ce qui a été levé, en mots.
	 *
	 * @return array{array{status: int, body: string}, int, string}
	 */
	private function replayToken(array $route, \user\User $eUser, array $server, string $body, array $address = []): array {

		$server += [
			'REQUEST_METHOD' => 'POST',
			'REQUEST_URI' => $route['name'],
			'HTTP_AUTHORIZATION' => NULL,
		];

		[$thrown, $writes] = $this->replayAttack($route, 'POST', $eUser, [], $address, $server, $body);

		$response = $this->readTokenResponse($thrown);
		$text = $this->describeThrown($thrown);

		if($response === NULL) {
			$response = ['status' => 0, 'body' => ''];
		} else {
			$text .= ' (statut '.$response['status'].')';
		}

		return [$response, $writes, $text];

	}

	/** @param array{status: int, body: string} $response */
	private static function isSuccess(array $response): bool {
		return ($response['status'] >= 200 and $response['status'] < 300);
	}

	/**
	 * Ce qu'un rejeu a levé, avec ce que le jugement en lira, lu avant le rejeu suivant : un `FailAction` gardé compterait
	 * aussi les échecs des rejeux qui le suivent (`describeThrown()`), et un code du témoin y passerait pour celui de B.
	 *
	 * @return array{thrown: \Throwable, text: string, passed: bool, refusedAimed: bool}
	 */
	private function readOutcome(array $route, \Throwable $thrown): array {

		return [
			'thrown' => $thrown,
			'text' => $this->describeThrown($thrown),
			'passed' => $this->hasPassed($route, $thrown),
			'refusedAimed' => (array_key_exists($route['key'], static::getStructureFields()) and $this->isRefusedAimedResponse($route['key'], $thrown)),
		];

	}

	/**
	 * Joue une attaque, et rend ce qu'elle a levé avec le nombre de requêtes d'écriture parties pendant le rejeu, sur
	 * toutes les tables. L'empreinte ne relit que la ligne de l'élément et sa trace : une route qui écrit ailleurs
	 * (une opération, un fichier attaché, une ligne d'une autre table) puis lève un refus serait comptée refusée sans
	 * cette mesure.
	 *
	 * Le journal des erreurs de dev ne s'écrit pas pendant le rejeu : un refus y insère sa ligne (`ErrorPhpLib`), qui
	 * se compterait comme une écriture de la route.
	 *
	 * @return array{\Throwable, int}
	 */
	private function replayAttack(array $route, string $method, \user\User $eUser, array $input, array $address, array $server = [], ?string $body = NULL): array {

		$saveError = \dev\ErrorPhpLib::$saveError;
		\dev\ErrorPhpLib::saveError(FALSE);

		try {

			$writes = $this->countWriteStatements();
			$this->forgetRequest();
			$thrown = $this->replayPage($route['request'], $route['name'], $method, $eUser, $input, $address, $server, $body);

			return [$thrown, $this->countWriteStatements() - $writes];

		} finally {
			\dev\ErrorPhpLib::saveError($saveError);
		}

	}

	/**
	 * Joue l'attaque d'une route de `getRolledBackInAimed()`, puis rouvre la transaction du test dès le retour de la page :
	 * ce qu'un banc écrit ensuite (`replayAimed()`, `tearDown()`) le serait sinon pour de bon. La page doit avoir annulé
	 * une fois, sans `COMMIT`, ce que disent les compteurs de la session. Perdue autrement, la transaction se rouvre aussi,
	 * et le banc s'arrête. `TransactionSentinel` ne lit que les `.t.php`, et ne voit pas cette réouverture.
	 *
	 * @return array{\Throwable, int}
	 */
	private function replayRolledBack(string $key, \Closure $replay): array {

		$commits = $this->countStatements(['Com_commit']);
		$rollbacks = $this->countStatements(['Com_rollback']);

		[$thrown, $writes] = $replay();

		if($this->getTransactionModel()->inTransaction()) {

			$this->assertFail($key.' (b) : la page n\'annule plus la transaction, la déclaration de getRolledBackInAimed() part');

			return [$thrown, $writes];

		}

		$commits = $this->countStatements(['Com_commit']) - $commits;
		$rollbacks = $this->countStatements(['Com_rollback']) - $rollbacks;

		$this->getTransactionModel()->beginTransaction();

		if($commits !== 0 or $rollbacks !== 1) {
			throw new \LogicException($key.' (b) : la transaction du test est perdue sans que la page l\'ait seulement annulée ('.$commits.' validation(s), '.$rollbacks.' annulation(s)), le banc s\'arrête');
		}

		return [$thrown, $writes];

	}

	/**
	 * Un rejeu part comme une requête neuve, sans ce que le processus du test a mémoïsé des exercices de A et de B. Une
	 * lecture qui trie la liste mémoïsée la trie pour tout le processus, `Collection::sort()` triant en place : quand
	 * la fabrique d'une fiche la laisse du plus ancien au plus récent (par exemple `Asset::properties()` sur
	 * `FinancialYearLib::getAll()`), la page qui suit prend le plus ancien, clos, pour celui qu'elle ouvre par défaut.
	 * L'identifiant seul suffit à `deleteCache()`, qui ne lit rien d'autre.
	 */
	private function forgetRequest(): void {

		if(StructureSetting::hasAccountingApp() === FALSE) {
			return;
		}

		foreach([FixtureLib::F1, FixtureLib::F2] as $structure) {
			\financialYear\FinancialYearLib::deleteCache(new Structure(['id' => $structure]));
		}

	}

	/** Les requêtes d'écriture jouées par le processus (`countStatements()`). */
	private function countWriteStatements(): int {
		return $this->countStatements(['Com_insert', 'Com_insert_select', 'Com_update', 'Com_update_multi', 'Com_delete', 'Com_delete_multi', 'Com_replace', 'Com_replace_select']);
	}

	/**
	 * Les requêtes des compteurs `$names` jouées depuis l'ouverture de chaque connexion du processus, lues dans les
	 * compteurs de session de MySQL. Le cadriciel ne compte que l'ensemble des requêtes, lectures comprises
	 * (`\Database::getQueryCount()`), et garde ses connexions dans une propriété privée de `\ModuleModel`, lue ici
	 * par réflexion. Une connexion ouverte pendant le rejeu part de zéro : son compte entier est celui du rejeu.
	 */
	private function countStatements(array $names): int {

		$count = 0;

		foreach(new \ReflectionProperty(\ModuleModel::class, 'db')->getValue() as $pdo) {

			$status = $pdo
				->select('SHOW SESSION STATUS WHERE Variable_name IN (\''.implode('\', \'', $names).'\')', \PDO::FETCH_KEY_PAIR)
				->fetchAll();

			$count += array_sum(array_map(intval(...), $status));

		}

		return $count;

	}

	/**
	 * Date pour la journée la visite de l'administrateur de B à sa structure, que l'attaque (b) ouvre : sans quoi la
	 * première attaque (b) écrirait `visitedAt` (`MemberLib::visit()`), une écriture légitime qui se lirait comme
	 * celle de la route.
	 */
	private function visitAttacker(): void {

		$eUserOnline = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($this->eUserAttacker);

		try {
			MemberLib::visit(StructureLib::getById(FixtureLib::F2));
		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

	/**
	 * La route ouvre la structure de A par un autre champ que `structure`, et désigne en plus quelque chose de A, qu'une
	 * attaque (b) sur la structure de B viserait : un champ d'`INPUTS` nomme A et l'élément fabriqué en est un autre ;
	 * ou l'élément fabriqué est la structure, et un champ d'`INPUTS` désigne un élément que le banc fabrique
	 * (`getInput()` change la valeur déclarée en autre chose qu'une date) ou nomme une structure du décor. Une saisie de
	 * dates et de littéraux qui ne nomment aucune structure (une année, un nom, un type) ne désigne rien de A : sur la
	 * structure de B, elle ne toucherait que B. Rend le champ d'`INPUTS` qui le décide, pour le message d'échec.
	 *
	 * Un champ nomme A quand `INPUTS` le déclare à `FixtureLib::F1`, et non quand la valeur que `getInput()` en tire
	 * vaut F1 : l'auto-incrément valant par table, l'identifiant d'un élément fabriqué peut valoir F1 sans désigner la
	 * structure, comme une proposition d'une base qui n'en porte que quelques-unes.
	 */
	private function getAimableInput(string $module, string $key, array $posted): ?string {

		$inputs = static::INPUTS[$key] ?? [];

		if($module !== Structure::class) {
			return array_search(FixtureLib::F1, array_intersect_key($posted, array_filter($inputs, fn($value) => $value === FixtureLib::F1)), TRUE) ?: NULL;
		}

		$structures = array_keys(FixtureLib::DECOR);

		foreach($inputs as $name => $value) {

			$valuePosted = $posted[$name] ?? NULL;

			if(
				($valuePosted !== $value and (is_string($valuePosted) === FALSE or preg_match('/^[0-9]{4}-[0-9]{2}(-[0-9]{2})?$/', $valuePosted) !== 1)) or
				(is_int($value) and in_array($value, $structures, TRUE))
			) {
				return $name;
			}

		}

		return NULL;

	}

	/**
	 * Juge l'attaque (b) d'une route de `getStructureFields()`, que le témoin a passée. B y passe les contrôles de la
	 * page sur sa propre structure : il doit être refusé par la borne qui cherche l'élément de A parmi ceux de la
	 * structure de l'adresse (`isRefusedOnElement()`), ou par un refus que le banc reconnaît route par route
	 * (`isRefusedAimedResponse()`) : un renvoi à sa structure par une page qui écarte l'élément en silence, ou un
	 * `\NotAction` qui ne nomme pas l'élément, ou qui nomme une structure quand l'élément de A en est une. Un refus
	 * qui ne nomme pas un tel élément ne juge rien : la page a refusé la structure de B, et non l'élément de A. Le banc
	 * ne juge pas non plus quand B finit comme le témoin, sur le même refus à la même ligne (le témoin passe alors par
	 * un `\NotAction` de l'action, `hasPassed()`), ni quand tous deux finissent sur un `FailAction`, quels qu'en soient
	 * les codes, ni quand B est refusé avant l'action d'un geste de `ModulePage`.
	 *
	 * Une création refusée par le `validate` de son geste (`isRefusedByCreation()`) se juge par le contre-témoin
	 * (`getAimedOwnInput()`) : B finit sur sa structure, avec son élément, comme le témoin sur A, et seul l'élément de A
	 * l'arrête. Une route qui déclare un contre-témoin sans être dans ce cas l'exige de même.
	 *
	 * @param array $outcome ce que B obtient, comme `$outcomeWitness` pour le témoin et `$outcomeOwn` pour le contre-témoin, NULL sans lui (`readOutcome()`)
	 * @param array<string, int[]> $posted les éléments de A que l'attaque a postés, module => identifiants
	 */
	private function judgeAimed(array $route, array $outcome, array $outcomeWitness, ?array $outcomeOwn, array $posted): void {

		$key = $route['key'];
		$thrown = $outcome['thrown'];

		if($outcomeOwn !== NULL and $outcomeOwn['text'] !== $outcomeWitness['text']) {

			$this->assertFail($key.' (b) : le banc ne juge pas, B ne va pas aussi loin que le témoin avec son propre élément : '.$outcomeOwn['text']);

		} else if($this->isRefusedByCreation($route, $thrown)) {

			if($outcomeOwn === NULL) {
				$this->assertFail($key.' (b) : le banc ne juge pas, la création est refusée avant son action sans nommer l\'élément de A, et getAimedOwnInput() n\'y rejoue pas B sur le sien : '.$outcome['text']);
			}

		} else if(
			$this->isRefusedOnElement($thrown, $posted) === FALSE and
			$outcome['refusedAimed'] === FALSE
		) {

			if(
				$thrown instanceof \NotAction or
				$thrown instanceof \DisabledPage or
				($thrown instanceof ReplayWithoutActionException and $thrown->output === '')
			) {
				$this->assertFail($key.' (b) : le banc ne juge pas, le refus ne nomme aucun élément de A : '.$outcome['text']);
			} else {
				$this->breaches[$key] ??= 'attaque (b) sur la structure de B, B passe la borne de l\'élément de A et obtient '.$outcome['text'];
			}

		} else if($outcome['text'] === $outcomeWitness['text']) {
			$this->assertFail($key.' (b) : le banc ne juge pas, B finit sur sa structure comme le témoin sur A, par '.$outcome['text']);
		} else if($thrown instanceof \FailAction and $outcomeWitness['thrown'] instanceof \FailAction) {
			// Le code reconnu pour B peut être celui que le témoin aurait reçu plus loin, ou qu'il reçoit avec un autre
			$this->assertFail($key.' (b) : le banc ne juge pas, une saisie refusée arrête aussi le témoin : B obtient '.$outcome['text'].', le témoin '.$outcomeWitness['text']);
		} else if(
			$route['gesture'] !== NULL and
			$this->isThrownFromEmpty($route, $thrown) === FALSE and
			(($route['variables']['action'] ?? NULL) instanceof \Closure) and
			$this->isThrownFrom($thrown, $route['variables']['action']) === FALSE
		) {
			$this->assertFail($key.' (b) : le banc ne juge pas, la page refuse B avant son action, par '.$outcome['text']);
		} else {

			$refusal = $this->readRefusal($thrown);

			if($refusal !== NULL and $refusal[1] === NULL) {
				$this->boundsUsed[$refusal[0]] = TRUE;
			}

		}

	}

	/**
	 * Juge l'attaque (b) d'une route de `getStructureFieldsOwnElement()`, que le témoin a passée et qui n'a pas écrit la
	 * ligne de A. La page lit l'élément par la structure de B : B doit passer, sans quoi le banc n'a rien éprouvé (la
	 * structure de B n'est pas prête pour la page), et l'élément que la page a chargé ne doit pas être celui de A, dont
	 * l'identifiant était posté : lu par la page, il serait écrit ou montré à B dès que la saisie le permet, même quand
	 * celle du rejeu est refusée.
	 */
	private function judgeAimedOwn(array $route, array $outcome, ?\Element $eElementAimed, \Element $eElement): void {

		$key = $route['key'];

		if($eElementAimed !== NULL and $eElementAimed->notEmpty() and $eElementAimed->is($eElement)) {
			$this->breaches[$key] ??= 'attaque (b) sur la structure de B, la page charge pour B l\'élément de A et rend '.$outcome['text'];
		} else if($outcome['passed'] === FALSE) {
			$this->assertFail($key.' (b) : le banc ne juge pas, B n\'atteint pas l\'élément de sa propre structure : '.$outcome['text']);
		} else if($eElementAimed === NULL or $eElementAimed->empty() or $eElementAimed->getModule() !== $eElement->getModule()) {
			$this->assertFail($key.' (b) : le banc ne juge pas, la page ne dit pas quel élément de '.$eElement->getModule().' elle a chargé : '.$outcome['text']);
		}

	}

	/**
	 * Une création est refusée par le `validate` de son geste, avant son action : le refus porte sur l'élément neuf, du
	 * module de la route et sans identifiant, et nomme l'un des tests du geste. Un droit refusé sur la structure
	 * postée, ou sur un autre élément, n'en est pas un.
	 */
	private function isRefusedByCreation(array $route, \Throwable $thrown): bool {

		return (
			in_array($route['gesture'], self::$gesturesCreate, TRUE) and
			$thrown instanceof \NotAction and
			preg_match('/^Data [a-z ]+: \\\\?([A-Za-z0-9_\\\\]+) \(can not validate ([A-Za-z0-9_]+)\)/', $this->getRefusedText($thrown) ?? '', $match) === 1 and
			$match[1] === $route['module'] and
			in_array($match[2], $route['variables']['validate'], TRUE)
		);

	}

	/**
	 * Un refus levé dans l'action nomme l'élément de la route ou la structure de A, par une borne
	 * (`readRefusal()`). Un élément que la route reçoit en plus ne suffit pas : B y mettrait le sien. Un refus qui ne
	 * nomme rien non plus, `FailAction` compris : il peut tenir au compte ou à la saisie de B, et le banc qui en
	 * connaît un le déclare par `isRefusedResponse()`.
	 *
	 * La structure de A ne suffit que si l'attaque (b) se joue aussi sur celle de B (`$isPlayedOnB`) : une action qui ne
	 * garderait que la structure postée s'ouvrirait à B avec la sienne. Une garde que l'action ne pose que sous une
	 * condition de la saisie n'est éprouvée que sur la saisie du banc.
	 */
	private function isRefusedInAction(\Throwable $thrown, \Element $eElement, bool $isPlayedOnB): bool {

		$refusal = $this->readRefusal($thrown);

		return (
			$refusal === [$eElement->getModule(), $eElement['id']] or
			($isPlayedOnB and $refusal === [Structure::class, FixtureLib::F1])
		);

	}

	/**
	 * L'attaque (b) d'une route de `getStructureFields()` est refusée sur un élément de A (`readRefusal()`) : le refus
	 * nomme un élément que l'attaque a posté, module et identifiant (`Data does not exist: amap\Contract #12`), ou un
	 * module sans identifiant que le banc déclare dans `getStructureBounds()`. Un refus qui nomme la structure, un
	 * élément que l'attaque n'a pas désigné, ou rien, porterait sur la structure de B.
	 *
	 * @param array<string, int[]> $posted
	 */
	private function isRefusedOnElement(\Throwable $thrown, array $posted): bool {

		$refusal = $this->readRefusal($thrown);

		// La structure nommée est celle que B a mise dans le champ, la sienne
		if($refusal === NULL or $refusal[0] === Structure::class) {
			return FALSE;
		}

		[$module, $id] = $refusal;

		if($id !== NULL) {
			return in_array($id, $posted[$module] ?? [], TRUE);
		}

		return array_key_exists($module, static::getStructureBounds());

	}

	/**
	 * Le module et l'identifiant que nomme un refus de borne : l'élément introuvable (`NotExistsAction`), le droit refusé
	 * (`NotAllowedAction`, un `can*`), ou la propriété qui ne désigne pas ce qu'elle doit (`validateProperty()`). Une
	 * règle d'état (`accept*`, ou un `NotExpectedAction` levé à la main) n'en est pas une : elle dit l'état de l'élément,
	 * qu'un autre état laisserait passer, et non que B a été arrêté à la frontière. NULL pour un refus qui ne nomme
	 * rien.
	 *
	 * @return array{string, ?int}|null
	 */
	private function readRefusal(\Throwable $thrown): ?array {

		if(($thrown instanceof \NotAction) === FALSE) {
			return NULL;
		}

		$text = $this->getRefusedText($thrown) ?? '';

		if(
			$thrown instanceof \NotExpectedAction and
			str_contains($text, '(can not validate property ') === FALSE
		) {
			return NULL;
		}

		if(preg_match('/^Data [a-z ]+: \\\\?([A-Za-z0-9_\\\\]+)(?: #([0-9]+))?/', $text, $match) !== 1) {
			return NULL;
		}

		return [$match[1], isset($match[2]) ? (int)$match[2] : NULL];

	}

	/**
	 * Les éléments de A qu'une saisie poste, parmi ceux que le rejeu de la route a fabriqués (`fabricate()`), module =>
	 * identifiants.
	 *
	 * @return array<string, int[]>
	 */
	private function getPostedElements(array $values): array {

		$ids = self::getPostedIds($values);

		return array_filter(array_map(fn(array $fabricated) => array_values(array_intersect($fabricated, $ids)), $this->fabricated));

	}

	/**
	 * Les identifiants d'une saisie, listes comprises.
	 *
	 * @return int[]
	 */
	private static function getPostedIds(array $values): array {

		$ids = [];

		array_walk_recursive($values, function(mixed $value) use(&$ids) {
			if(is_int($value) or (is_string($value) and ctype_digit($value))) {
				$ids[] = (int)$value;
			}
		});

		return $ids;

	}

	/**
	 * La page a passé ses contrôles.
	 *
	 * Pour un geste de `ModulePage`, elle a levé depuis son action, quoi qu'elle ait levé hors d'une réponse que le banc
	 * lit comme un refus (`isRefusedResponse()`), ou elle a rendu une `\Action` qui n'est pas un refus : une action
	 * refusée par son propre code (`NotExpectedAction` sur une saisie incomplète) a donc passé les contrôles de l'élément.
	 * Pour une route `->get()` ou `->post()`, dont le contrôle et l'action vivent dans la même fonction, elle a rendu une
	 * `\Action` qui n'est pas un refus de contrôle (`isRefusal()`), ou elle a fini sans action en écrivant sa réponse sur
	 * la sortie. Une telle route qui passerait sans rien écrire sur la sortie ni en base, et ne livrerait que par un
	 * en-tête, Redis, un fichier ou un courriel, se lirait refusée. Une route qui ne trouve pas l'élément et répond par
	 * sa fonction `onEmpty`, lecture ou suppression, n'a rien lu ni rien écrit.
	 * Une lecture dont l'action lève `NotAllowedAction` non plus : elle ne rend que ce refus, quel que soit le contrôle
	 * qui l'a levé. Que ce contrôle soit le droit du lecteur ou l'état de l'élément, le témoin le départage : refusé lui
	 * aussi, la route est à déclarer non jugée.
	 */
	private function hasPassed(array $route, \Throwable $thrown): bool {

		if($route['gesture'] === NULL) {

			// Une route qui sert sa réponse par `echo` et se refuse par `return` n'a que sa sortie pour se distinguer
			if($thrown instanceof ReplayWithoutActionException) {
				return ($thrown->output !== '');
			}

			return ($thrown instanceof \Action and $this->isRefusal($route, $thrown) === FALSE);

		}

		if(
			$this->isThrownFromEmpty($route, $thrown) or
			$this->isRefusedResponse($thrown)
		) {
			return FALSE;
		}

		if(
			in_array($route['gesture'], self::$gesturesRead, TRUE) and
			$thrown instanceof \NotAllowedAction
		) {
			return FALSE;
		}

		$action = $route['variables']['action'] ?? NULL;

		if($action instanceof \Closure and $this->isThrownFrom($thrown, $action)) {
			return TRUE;
		}

		return ($thrown instanceof \Action and ($thrown instanceof \NotAction) === FALSE);

	}

	/**
	 * Le témoin, qui a passé les contrôles (`hasPassed()`), s'est arrêté dans l'action : elle a levé un `\NotAction`, ou une
	 * erreur qui n'est pas une `\Action`. Un `FailAction` n'est ni un arrêt ni un bout, et un renvoi compte pour un bout.
	 */
	private function isStopped(\Throwable $thrown): bool {

		return (
			$thrown instanceof \NotAction or
			(
				($thrown instanceof \Action) === FALSE and
				($thrown instanceof ReplayWithoutActionException) === FALSE
			)
		);

	}

	/**
	 * Ce qu'a levé la page est un refus de l'élément. Pour un geste de `ModulePage`, tout `\NotAction` levé hors de
	 * l'action. Pour une route `->post()`, un `NotAllowedAction` ou un `NotExistsAction`, d'où qu'ils viennent, un
	 * `NotExpectedAction` levé avant la fonction de la route (l'ouverture de la page, `connectByIds()`) ou dans elle par
	 * un contrôle (`validate()`, `validateProperty()`, `validateBatch()`…), ou une réponse que le banc sait lire comme
	 * un refus (`isRefusedResponse()`), ou la réponse d'une route qui n'a pas trouvé l'élément (`onEmpty`), ou une route
	 * `->get()` ou `->post()` qui a fini sans action ni sortie. Partout, la page de l'administration fermée par
	 * `validateSuper()`. Un `NotExpectedAction` levé par la route sur une saisie incomplète, après ses contrôles, n'en
	 * est pas un.
	 */
	private function isRefusal(array $route, \Throwable $thrown): bool {

		if(
			$this->isRefusedResponse($thrown) or
			$this->isThrownFromEmpty($route, $thrown)
		) {
			return TRUE;
		}

		if($thrown instanceof ReplayWithoutActionException) {
			return ($route['gesture'] === NULL and $thrown->output === '');
		}

		// Seule la page de l'administration du site, fermée à qui n'est pas de l'équipe, se lit comme un refus : une
		// fonctionnalité fermée (`Settings::checkFeature()`) lève la même exception sans rien dire de l'élément
		if($thrown instanceof \DisabledPage) {
			return self::isThrownBy($thrown, 'validateSuper', \DisabledPage::class);
		}

		if(($thrown instanceof \NotAction) === FALSE) {
			return FALSE;
		}

		// Un droit refusé ou un élément introuvable ne viennent que d'un contrôle, que la route l'écrive elle-même ou non
		if(
			$route['gesture'] !== NULL or
			$thrown instanceof \NotAllowedAction or
			$thrown instanceof \NotExistsAction
		) {
			return TRUE;
		}

		if($this->isThrownFrom($thrown, $route['closure']) === FALSE) {
			return TRUE;
		}

		// La pile se lit depuis le refus jusqu'à la fonction de la route : un contrôle appelé par elle s'y trouve
		$function = new \ReflectionFunction($route['closure']);

		foreach($thrown->getTrace() as $frame) {

			if(preg_match('/^(validate|connectByIds$)/', $frame['function']) === 1) {
				return TRUE;
			}

			if(
				($frame['file'] ?? NULL) === $function->getFileName() and
				$frame['line'] >= $function->getStartLine() and
				$frame['line'] <= $function->getEndLine()
			) {
				return FALSE;
			}

		}

		return FALSE;

	}

	/**
	 * Ce qu'a levé la route vient de sa fonction `onEmpty`, que `ModulePage` appelle quand l'identifiant ne désigne
	 * aucun élément (`elementCallback()`, `doDelete()`) : elle n'a rien lu ni rien écrit. La fonction se reconnaît à
	 * l'appel que Module.php lui fait, sous son nom de fonction anonyme, et non à ses lignes : dans le dépôt, `onEmpty`
	 * s'ouvre sur la ligne qui ferme l'action, et l'action, appelée par `Closure::call()`, n'a pas d'appel venu de
	 * Module.php sous son propre nom.
	 */
	private function isThrownFromEmpty(array $route, \Throwable $thrown): bool {

		$onEmpty = $route['variables']['onEmpty'] ?? NULL;

		if(($onEmpty instanceof \Closure) === FALSE) {
			return FALSE;
		}

		$name = new \ReflectionFunction($onEmpty)->getName();
		$moduleFile = new \ReflectionClass(\ModulePage::class)->getFileName();

		foreach($thrown->getTrace() as $frame) {

			if(
				$frame['function'] === $name and
				($frame['file'] ?? NULL) === $moduleFile
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * La transaction du test est encore ouverte. Un rejeu qui l'a annulée ou validée laisse la suite s'écrire pour de
	 * bon : le banc s'arrête sur la route qui l'a perdue.
	 *
	 * Une page qui lève entre son `beginTransaction()` et son `commit()` laisse un étage de plus sur la pile, que la fin
	 * de la requête emporte en production. Le banc le referme : sous l'étage du test, `commit()` ne fait que dépiler,
	 * sans rien valider en base (`ModuleModel::commit()`).
	 */
	private function assertTransaction(string $replay): bool {

		while((\ModuleModel::getTransactionStates()[$this->getServer()]['stack'] ?? 0) > 1) {
			$this->getTransactionModel()->commit();
		}

		$lost = array_filter(\ModuleModel::getTransactionStates(), fn(array $state) => ($state['stack'] >= 1 and $state['connection'] === FALSE));

		return $this->assertTrue($this->getTransactionModel()->inTransaction() and $lost === [], $replay.' : la transaction du test est perdue, le banc s\'arrête');

	}

	/** Le serveur de la transaction du test, celui de la base commune. */
	private function getServer(): string {
		return array_key_first(array_filter(\ModuleModel::getTransactionStates(), fn(array $state) => $state['stack'] >= 1)) ?? '';
	}

	/** Le banc fabrique des éléments qui vivent dans la base de leur structure. */
	private function hasStructureDatabase(): bool {

		foreach(static::MODULES as $module) {
			if($this->isInStructureDatabase($module)) {
				return TRUE;
			}
		}

		return FALSE;

	}

	/**
	 * La ligne de l'élément telle qu'elle est en base, colonne par colonne, un élément délégué réduit à son
	 * identifiant, suivie de sa trace (`getTrace()`). Une ligne supprimée rend NULL. Un élément de la base de sa
	 * structure se relit dans celle de A.
	 */
	private function getFingerprint(string $module, \Element $eElementCreated, bool $inStructureDatabase): ?string {

		if($inStructureDatabase) {
			$this->connectStructure(FixtureLib::F1);
		}

		$eElement = $module::model()
			->select($module::model()->getProperties())
			->whereId($eElementCreated['id'])
			->get();

		if($eElement->empty()) {
			return NULL;
		}

		$values = [];

		foreach($eElement->getArrayCopy() as $property => $value) {
			if($value instanceof \Element) {
				$values[$property] = $value->empty() ? NULL : $value['id'];
			} else if(is_object($value)) {
				$values[$property] = serialize($value);
			} else {
				$values[$property] = $value;
			}
		}

		return json_encode([$values, $this->getTrace($eElement)]);

	}

}
?>
