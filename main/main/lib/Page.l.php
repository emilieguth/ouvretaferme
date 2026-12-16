<?php
namespace main;

class PageLib {

	use \Notifiable;

	/**
	 * Un visiteur arrive sur la présentation du site, qui n'est pas publiée : sans elle, l'accueil
	 * est la connexion.
	 */
	public static function displayAnonymousHome(\stdClass $data): void {

		if(\structure\StructureSetting::hasPresentationPackage()) {
			self::notify('displayAnonymousHome', $data);
		}

		throw new \RedirectAction('/user/log:form');

	}

	/**
	 * La newsletter de l'accueil vit dans base/mail, que la version publique n'installe pas, et son
	 * formulaire ne se propose pas à qui y est déjà inscrit.
	 */
	public static function hasNewsletterForm(\user\User $eUser): bool {

		if(\structure\StructureSetting::hasMailPackage()) {
			return self::notify('hasNewsletterForm', $eUser)[0];
		} else {
			return FALSE;
		}

	}

	/**
	 * L'import des anciens exercices vit dans la comptabilité, que la version publique n'installe pas.
	 * /import-comptabilite le propose d'abord pour une ferme possédée qui n'a pas encore d'historique
	 * comptable, la première trouvée, puisque son bouton mène à la demande de cette ferme.
	 */
	public static function getAccountingImportStructure(\Collection $ccStructureUser): \structure\Structure {

		if(
			\structure\StructureSetting::hasAccountingApp() and
			$ccStructureUser->offsetExists(\structure\Structure::PRODUCER)
		) {
			return \company\CompanyLib::getOwnedStructureWithoutHistory($ccStructureUser[\structure\Structure::PRODUCER]);
		} else {
			return new \structure\Structure();
		}

	}

	// Les nombres de l'outil des aides vivent dans aid, que la version publique n'installe pas.
	public static function getAidSelections(): array {
		return self::notify('getAidSelections')[0];
	}

	// Les outils qu'un écran propose d'ouvrir depuis l'extérieur de la structure, aides ou registre, sont ceux d'une ferme : ni une AMAP ni un groupe de la personne n'y mènent.
	public static function getProducerStructure(\Collection $ccStructureUser): \structure\Structure {

		if($ccStructureUser->offsetExists(\structure\Structure::PRODUCER)) {
			return $ccStructureUser[\structure\Structure::PRODUCER]->first();
		} else {
			return new \structure\Structure();
		}

	}

	/**
	 * Une page qui sert à tous les comptes d'un appareil, comme la coquille de la caisse, n'ouvre pas de session, ni
	 * une page de site servie sous un hôte qui porte aussi des comptes, que lit le constructeur des pages de site.
	 * La caisse et l'observateur de l'hôte appartiennent au code de la commercialisation, que l'export public retire.
	 */
	public static function isWithoutSession(): bool {

		if(\structure\StructureSetting::hasCommercialisationApp()) {

			// notify() prend ses arguments par référence
			$page = LIME_PAGE_REQUESTED;

			return (
				in_array(TRUE, self::notify('isWithoutSession', $page), TRUE) or
				\selling\MarketDeviceLib::isWithoutSession($page)
			);

		} else {
			return FALSE;
		}

	}

	/**
	 * Sur la démo, où toute autre requête ouvre une session connectée d'office, ce qui n'en reçoit pas : la page
	 * que lisent les robots, et une route distante, que le générateur de PDF appelle sans cookie à chaque rendu.
	 */
	public static function isWithoutDemoSession(\stdClass $data): bool {

		if(OTF_DEMO === FALSE) {
			return FALSE;
		}

		return (
			LIME_REQUEST_PATH === '/robots.txt' or
			$data->__page['type'] === 'remote'
		);

	}

	/**
	 * Sur une installation fermée aux visiteurs (`MainSetting::$anonymousOpen`), l'API n'ouvre pas de session : son
	 * jeton d'accès suffit, la requête connecte son compte pour elle seule (`\ApiData::connect()`, dans
	 * main/Lime.s.php), et une intégration qui rejoue ses appels sans cookie y laisserait une session neuve à chaque
	 * appel. Jugée sur la page résolue, comme `acceptAnonymous()`.
	 *
	 * La fermeture aux visiteurs n'est pas la raison de la règle, qui vaudrait partout : elle en borne l'étendue. Une
	 * ressource qui lirait ou écrirait la session lèverait sans elle, et l'étendre à la production demande d'abord de
	 * jouer chaque ressource de l'API sans session, celles de la caisse comprises.
	 */
	public static function isWithoutApiSession(string $request, string $name): bool {
		return (MainSetting::$anonymousOpen === FALSE and $request.':'.$name === 'api/index:index');
	}

	/**
	 * Une requête qui dépose un fichier est refusée sur une installation qui n'en reçoit pas
	 * (`MainSetting::$uploadOpen`), pour la raison donnée dans common(). Une route distante est signée par le serveur.
	 */
	public static function acceptUpload(array $files, string $type): bool {
		return (MainSetting::$uploadOpen or $type === 'remote' or self::hasUpload($files) === FALSE);
	}

	/**
	 * Un fichier est-il vraiment arrivé ? Un formulaire dont le champ de fichier est resté vide le poste quand même,
	 * avec l'erreur `UPLOAD_ERR_NO_FILE` : celui-là s'envoie. `$files` a la forme de `$_FILES`, où l'erreur d'un champ
	 * multiple (`fichiers[]`) est un tableau, à plusieurs niveaux pour un champ imbriqué.
	 */
	public static function hasUpload(array $files): bool {

		$received = FALSE;

		foreach($files as $file) {

			$errors = [$file['error']];

			array_walk_recursive($errors, function(int $error) use(&$received) {
				$received = ($received or $error !== UPLOAD_ERR_NO_FILE);
			});

		}

		return $received;

	}

	/**
	 * Une page servie à qui n'a pas de session : partout, sauf sur une installation fermée aux visiteurs
	 * (`MainSetting::$anonymousOpen`), qui n'admet que `MainSetting::ANONYMOUS_SERVED`, `MainSetting::ANONYMOUS_SERVED_CLOSED` et les routes distantes, que
	 * le serveur appelant signe, et `MainSetting::ANONYMOUS_SERVED_MOBILE` là où l'appli de la caisse se connecte
	 * (`MainSetting::$anonymousMobileOpen`). Jugée sur la page résolue, jamais sur l'adresse, qu'un `limeName` forgé
	 * change.
	 */
	public static function acceptAnonymous(string $request, string $name, string $type): bool {

		return (
			MainSetting::$anonymousOpen or
			$type === 'remote' or
			array_key_exists($request.':'.$name, MainSetting::ANONYMOUS_SERVED) or
			array_key_exists($request.':'.$name, MainSetting::ANONYMOUS_SERVED_CLOSED) or
			(MainSetting::$anonymousMobileOpen and array_key_exists($request.':'.$name, MainSetting::ANONYMOUS_SERVED_MOBILE))
		);

	}

	/**
	 * Le refus d'un visiteur d'une installation fermée (`acceptAnonymous()`). Le navigateur reçoit la page qui dit où
	 * l'on entre, rendue sans session : la page d'erreur du produit (`error:403`) renverrait vers la connexion, elle-même
	 * fermée. Une requête ajax ou distante garde un code nu, que rien n'afficherait.
	 */
	public static function refuseAnonymous(\stdClass $data, string $requestedWith): \Action {

		if($requestedWith !== 'http') {
			return new \StatusAction(403);
		}

		$data->browserObsolete = \util\HttpLib::isObsolete();
		self::setAnonymous($data);

		$action = new \ViewAction($data, self::getAnonymousRefusalView());
		$action->setStatusCode(403);

		return $action;

	}

	/**
	 * La vue qui refuse un visiteur d'une installation fermée, celle de l'installation quand un package fermé à la
	 * publication la tient, celle du bac à sable sinon.
	 */
	public static function getAnonymousRefusalView(): string {

		$views = array_filter(self::notify('getAnonymousRefusalView'));

		if($views) {
			return reset($views);
		}

		return '/error:403Sandbox';

	}

	/**
	 * Ce que reçoit une page servie sans ouvrir de session, et la page qui refuse un visiteur.
	 */
	private static function setAnonymous(\stdClass $data): void {

		$data->eUserOnline = new \user\User();
		$data->userDeletedAt = NULL;
		$data->isLogged = FALSE;
		$data->ccStructureUser = new \Collection();
		// Ce que reçoit une requête anonyme qui ouvre une session : une route distante le lit comme partout ailleurs,
		// où elle arrive sans session connectée.
		$data->nStructureUser = 0;
		$data->hasLearning = FALSE;
		$data->hasCommunityHome = FALSE;
		$data->hasAvatar = FALSE;
		$data->notificationsUnseen = [];
		$data->logInExternal = NULL;
		$data->tip = NULL;

	}

	/**
	 * La requête porte-t-elle un cookie qui peut ouvrir une session connectée, celui de la session ou celui de la
	 * reconnexion ? Sa seule présence : ce qu'il vaut se juge à l'ouverture de la session. `$cookies` a la forme de
	 * `$_COOKIE`.
	 */
	public static function hasSessionCookie(array $cookies): bool {

		return (
			isset($cookies[\session\SessionLib::getCookieName('session'.LIME_ENV)]) or
			isset($cookies[\session\SessionLib::getCookieName('autologin')])
		);

	}

	/**
	 * La requête porte-t-elle le cookie d'une session que le serveur connait ?
	 */
	private static function hasDemoSession(): bool {

		$sid = COOKIE(\session\SessionLib::getCookieName('session'.LIME_ENV));

		return ($sid !== NULL and \session\SessionLib::validateSid($sid));

	}

	/**
	 * La vue d'une page introuvable, quand l'hôte qui la sert a la sienne, NULL pour celle du logiciel. Les
	 * observateurs appartiennent au code de la commercialisation, que l'export public retire.
	 */
	public static function getNotFoundView(): ?string {

		if(\structure\StructureSetting::hasCommercialisationApp()) {

			$views = array_filter(self::notify('getNotFoundView'));

			if($views) {
				return reset($views);
			}

		}

		return NULL;

	}

	/**
	 * Un hôte qui ne sert qu'une partie des pages d'un package les juge sur la page résolue, jamais sur l'adresse,
	 * qu'un `limeName` forgé change : circuitscourts.fr sert l'espace de l'adhérent d'une AMAP, dont les pages portent
	 * aussi les gestes du bureau. Les observateurs appartiennent au code de la commercialisation, que l'export public
	 * retire.
	 */
	public static function acceptPage(): bool {

		if(\structure\StructureSetting::hasCommercialisationApp() === FALSE) {
			return TRUE;
		}

		// notify() prend ses arguments par référence
		$request = \Page::getRequest();
		$name = \Page::getName();

		return (in_array(FALSE, self::notify('acceptPage', $request, $name), TRUE) === FALSE);

	}

	/**
	 * `acceptPage()` pour une adresse où envoyer le navigateur, jugée sur la page que le routeur lui choisira, sous GET.
	 */
	public static function acceptUrl(string $url): bool {

		if(\structure\StructureSetting::hasCommercialisationApp() === FALSE) {
			return TRUE;
		}

		[$request, $name] = \Page::resolve(ltrim(parse_url($url, PHP_URL_PATH), '/'), 'GET');

		return (in_array(FALSE, self::notify('acceptPage', $request, $name), TRUE) === FALSE);

	}

	/**
	 * Un hôte qui ne sert qu'un type de structure refuse de rendre les écrans des autres : circuitscourts.fr sert le
	 * bureau d'une AMAP, sous les mêmes adresses `/ferme/{id}/…` qu'une ferme. Les observateurs appartiennent au
	 * code de la commercialisation, que l'export public retire.
	 */
	public static function acceptStructure(\structure\Structure $eStructure): bool {

		if(\structure\StructureSetting::hasCommercialisationApp() === FALSE) {
			return TRUE;
		}

		return (in_array(FALSE, self::notify('acceptStructure', $eStructure), TRUE) === FALSE);

	}

	/**
	 * Là où seul un lien d'une autre installation connecte (`\user\UserSetting::$remoteOnly`, sur hier), une session
	 * connectée sans borne de structures, celle qu'ouvrirait le cookie de reconnexion d'un compte de la copie, se ferme
	 * et la requête continue sans compte (décidé le 2026-11-27).
	 */
	public static function closeUnrestricted(\user\User $eUserOnline): \user\User {

		if(
			\user\UserSetting::$remoteOnly === FALSE or
			$eUserOnline->empty() or
			\user\RemoteLoginLib::getRestrictedStructures() !== NULL
		) {
			return $eUserOnline;
		}

		\user\ConnectionLib::logOut($eUserOnline);
		\user\ConnectionLib::setOnline(new \user\User());

		return \user\ConnectionLib::getOnline();

	}

	public static function common(\stdClass $data): void {

		$data->tos = NULL;
		$data->isTab = FALSE;
		$data->isTabEnabled = FALSE;
		$data->instanceTeam = FALSE;

		// Avant le retour de la ligne de commande, qu'une requête de dev peut demander. Un 404 nu, sans page d'erreur
		// ni ligne au journal : la page refusée existe, seule son adresse sous cet hôte est fausse.
		if(self::acceptPage() === FALSE) {
			throw new \StatusAction(404);
		}

		if(\Route::getRequestedWith() === 'cli') {
			return;
		}

		// Une installation fermée aux visiteurs leur répond 403 en trois endroits, un par chemin de cette méthode, sans
		// ligne au journal (`refuseAnonymous()`). Sans cookie, la requête ne peut être que celle d'un visiteur : refusée
		// avant le dépôt, la maintenance et l'ouverture d'une session, qu'un robot écrirait à chaque requête.
		if(self::acceptAnonymous(\Page::getRequest(), \Page::getName(), $data->__page['type']) === FALSE and self::hasSessionCookie($_COOKIE) === FALSE) {
			throw self::refuseAnonymous($data, \Route::getRequestedWith());
		}

		$data->browserObsolete = \util\HttpLib::isObsolete();

		// Sur la démo et le bac à sable, aucun fichier ne se dépose, par quelque page que ce soit : la garde est ici, que toute page
		// traverse, plutôt que sur chaque page qui lit un envoi, où la prochaine l'oublierait. Une route distante
		// est signée par le serveur lui-même.
		if(OTF_DEMO and self::hasUpload($_FILES) and $data->__page['type'] !== 'remote') {
			throw new \FailAction('user\User::demo.write');
		}

		if(self::acceptUpload($_FILES, $data->__page['type']) === FALSE) {
			throw new \FailAction('user\User::sandbox.upload');
		}

		if(LIME_REQUEST_PATH !== '/maintenance' and MainSetting::MAINTENANCE === TRUE) {
			throw new \RedirectAction('/maintenance');
		}

		if(
			str_starts_with(LIME_PAGE_REQUESTED, 'public/') or
			self::isWithoutSession() or
			self::isWithoutDemoSession($data) or
			self::isWithoutApiSession(\Page::getRequest(), \Page::getName())
		) {

			// Ce chemin n'ouvre pas de session, même quand la requête porte un cookie
			if(self::acceptAnonymous(\Page::getRequest(), \Page::getName(), $data->__page['type']) === FALSE) {
				throw self::refuseAnonymous($data, \Route::getRequestedWith());
			}

			self::setAnonymous($data);
			return;
		}

		// Demo
		if(OTF_DEMO) {

//			if(\structure\DemoLib::isRebuilding()) {

//				if(LIME_PAGE_REQUESTED !== 'maintenance:demo') {
//					throw new \RedirectAction(\Lime::getUrl().'/maintenance:demo');
//				}

//				$data->eUserOnline = new \user\User();
//				$data->userDeletedAt = NULL;
//				$data->isLogged = FALSE;
//				$data->ccStructureUser = new \Collection();

//				return;

//			}

			// Une requête sans session en ouvre une, connectée d'office : le poste se juge avant, pour qu'un robot
			// qui ne garde pas son cookie n'en écrive pas une par requête. Un 429 nu, sans page ni session.
			if(self::hasDemoSession() === FALSE and \user\ThrottleLib::acceptDemoSession() === FALSE) {
				throw new \StatusAction(429);
			}

			// Open session
			\session\SessionLib::init();

			if(\user\ConnectionLib::getOnline()->empty()) {
				\user\ConnectionLib::logInUser(new \user\User(['id' => \structure\DemoLib::USER]));
			}

		} else {

			// Open session
			\session\SessionLib::setCache(new \RedisCache());
			\session\SessionLib::init();

		}

		$data->isTab = \session\SessionLib::isTab();
		$data->isTabEnabled = \session\SessionLib::isTabEnabled();

		// Add user to page
		$data->eUserOnline = \user\ConnectionLib::getOnline();

		$data->eUserOnline = self::closeUnrestricted($data->eUserOnline);

		// La session ouverte par l'équipe sur une installation qu'un package fermé à la publication tient, que sa bande nomme
		$data->instanceTeam = in_array(TRUE, self::notify('isInstanceTeam'), TRUE);

		// Add log info
		$data->isLogged = \user\ConnectionLib::isLogged();

		// Un cookie de session expirée, fermée ou forgée
		if($data->isLogged === FALSE and self::acceptAnonymous(\Page::getRequest(), \Page::getName(), $data->__page['type']) === FALSE) {
			throw self::refuseAnonymous($data, \Route::getRequestedWith());
		}

		if($data->isLogged) {

			$data->userDeletedAt = \session\SessionLib::get('userDeletedAt');
			$data->ccStructureUser = \structure\StructureLib::getOnline();
			$data->nStructureUser = $data->ccStructureUser->countByDepth();

			// Le garde de déconnexion du gabarit lit les fonctionnalités de chaque structure du compte, déjà chargées
			// avec elles : sans le mémo, chaque lecture en coûterait une requête.
			\structure\FeatureLib::memorizeFromStructures($data->ccStructureUser);
			$data->hasLearning = \learning\CourseLib::isOpenByStructures($data->ccStructureUser);

			// L'accueil communautaire lie un écran de la commercialisation à la présence de la communauté : là où elle se
			// promeut au compte (`ForumLib::isPromoted()`), l'espace client quitte l'accueil pour Mes commandes, qu'annonce le
			// menu du compte. Ailleurs, dont la version publique qui ne l'installe pas, l'accueil reste celui qui porte
			// l'espace client.
			$data->hasCommunityHome = ForumLib::isPromoted($data->eUserOnline);

			$data->hasAvatar = \user\UserAvatarLib::isOpenByStructures($data->ccStructureUser);

			// L'avatar accompagne l'utilisateur connecté comme sa photo : un écran qui l'affiche n'a pas à le recharger
			$data->eUserOnline['eUserAvatar'] = \user\UserAvatarLib::getByUser($data->eUserOnline);

			$data->notificationsUnseen = \structure\MemberLib::getUnseenByStructure();

			// Les constructeurs passent avant la page : sur « J'accepte » ou le refus, la tacite devancerait le geste
			if(in_array(LIME_PAGE_REQUESTED, ['user/tos:doAccept', 'user/tos:doLater'], TRUE)) {
				$data->tos = \user\TosLib::getPending($data->eUserOnline);
			} else {
				$data->tos = \user\TosLib::acceptOnUse($data->eUserOnline);
			}

		} else {

			$data->userDeletedAt = NULL;
			$data->ccStructureUser = new \Collection();
			$data->nStructureUser = 0;
			$data->hasLearning = FALSE;
			$data->hasCommunityHome = FALSE;
			$data->hasAvatar = FALSE;
			$data->notificationsUnseen = [];

		}

		$data->logInExternal = \user\ConnectionLib::checkLoginExternal();

		if($data->logInExternal !== NULL) {
			\user\AdminLogLib::recordExternal($data->logInExternal[1], $data->logInExternal[0]);
		}
/*
		$package = $data->__page['package'];
		$app = \Package::getApp($package);

		if(
			($app === 'accounting' or $package === 'securing') and
			str_starts_with(LIME_REQUEST_PATH, '/public') === FALSE and
			str_starts_with(LIME_REQUEST_PATH, '/articles') === FALSE and
			str_starts_with(LIME_REQUEST_PATH, '/invoicing/admin') === FALSE
		) {

			\company\CompanyLib::load($data);

		}
*/

		// In some specific cases of redirections after network login we need to load datas before displaying a message
		$error = GET('error');
		if(
			in_array($error, ['user:connectionBanned', 'user:signUpBanned']) and
			\session\SessionLib::exists('activeBanForUser')
		) {
			$data->errorOptions = \session\SessionLib::get('activeBanForUser');
			\session\SessionLib::delete('activeBanForUser');
		}

		$data->tip = NULL;

		\structure\StructureSentinelLib::resolve($data);

	}

}
?>
