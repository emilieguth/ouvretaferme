<?php
namespace user;

/**
 * L'acceptation des CGU de Ouvretaferme, une ligne par version acceptée.
 *
 * Les versions et leur date d'entrée en vigueur sont dans `UserSetting::$tos`, la date sous laquelle
 * chacune se cite dans `UserSetting::$tosDatedAt`. Une version qui ouvre la fenêtre se déclare dès sa
 * mise en ligne, avec la date du préavis écoulé, et la fenêtre l'annonce dès que
 * `MainSetting::CGU_POPUP` est ouvert, c'est-à-dire dès que `cgu.pdf` porte son texte. Aucun e-mail ne
 * part. Elle ne s'applique qu'à cette date, et la précédente reste en vigueur jusque-là. Une version de
 * `UserSetting::$tosWithoutWindow` se déclare à sa date d'application, sans préavis ni annonce : elle
 * n'ouvre pas la fenêtre et ne s'accepte pas tacitement, la fenêtre présente la précédente
 * (`getWindowVersion()`).
 *
 * Les façons d'accepter, que la colonne `mode` distingue :
 * - `SIGNUP` : la case cochée à l'inscription, ou l'entrée dans une première structure, par sa
 *   création ou par une invitation, d'un compte qui n'avait encore rien accepté (un client de boutique
 *   qui devient producteur ou membre d'une équipe) ;
 * - `EXPLICIT` : « J'accepte » dans la fenêtre qui présente une version annoncée, pas encore en
 *   vigueur, y compris quand le clic part d'une fenêtre restée ouverte après l'entrée en vigueur.
 *   « Plus tard » la ferme jusqu'à la connexion suivante ;
 * - `FEATURE` : l'envoi d'un fichier qu'une IA peut lire, depuis un écran qui l'a dit (`acceptOnFeature()`),
 *   à partir de la première version qui nomme Anthropic ; `feature` dit lequel. Quand l'envoi part sans écran,
 *   par une adresse e-mail ou par l'API, c'est le geste qui le précède, sur l'écran qui donne l'adresse ou
 *   crée la clé. Le même geste accepte, au nom de la même personne, la dernière version des CGV pour
 *   la structure connectée (`\structure\TermsLib::accept()`) ;
 * - `SUBSCRIPTION` : la souscription d'une offre, payée ou à l'essai, qui accepte les CGV et cite les CGU
 *   à côté (`acceptOnSubscription()`) ;
 * - `HISTORIC` : la reprise des comptes existants au déploiement, datée de leur création ;
 * - `TACIT` : le premier écran chargé après l'entrée en vigueur, par un compte qui avait accepté une
 *   version précédente : continuer à utiliser le service vaut acceptation (CGU, article 12). La
 *   fenêtre présente ensuite une fois ce qui a changé, sans rien demander. Le lien de refus de la
 *   fenêtre d'une version annoncée n'en pose pas : la session qui l'a suivi va fermer le compte ou
 *   exporter ses données, et la règle ne reprend qu'à la connexion suivante. Celui de la fenêtre
 *   d'une version en vigueur arrive une fois la tacite enregistrée, et mène à la fermeture du compte.
 *
 * Seul un compte qui a déjà accepté une version se voit présenter la suivante. Un compte créé depuis
 * une boutique n'a rien accepté : ses conditions sont celles du commerçant, et se connecter ne
 * l'engage pas envers Ouvretaferme. Une connexion en tant qu'un autre compte n'engage que
 * l'administrateur, et l'API n'est ouverte que par un compte qui a déjà accepté. L'API ne charge aucun
 * écran : un compte qui ne passe que par elle après l'entrée en vigueur n'enregistre pas de `TACIT`.
 *
 * Les lignes sont une preuve : aucune purge, elles ne partent qu'avec la suppression physique du
 * compte (`DropLib::delete()`).
 */
class TosLib extends TosCrud {

	// La dernière version, annoncée ou déjà en vigueur : la première se présente dans la fenêtre pour être acceptée, la seconde s'accepte en continuant puis s'y présente une fois
	const ANNOUNCED = 'announced';
	const EFFECTIVE = 'effective';

	// La version reportée par « Plus tard » ou refusée par le lien de refus, jusqu'à la fin de la session
	const SESSION_LATER = 'tosLater';
	const SESSION_REFUSED = 'tosRefused';

	// La version acceptée tacitement dans cette session et pas encore présentée dans la fenêtre
	const SESSION_TACIT = 'tosTacit';

	// Lu une fois ici pour qu'un test puisse ouvrir ou fermer la fenêtre sans toucher à la constante
	public static bool $popup = \main\MainSetting::CGU_POPUP;
	public static bool $feature = UserSetting::TOS_FEATURE;

	public static function getCurrentVersion(): int {

		return self::getVersionAt(\Clock::date());

	}

	/**
	 * Une date antérieure à la première version rend celle-ci : un compte entré avant que les CGU
	 * existent n'a jamais connu d'autre texte.
	 */
	public static function getVersionAt(string $date): int {

		$current = array_key_first(UserSetting::$tos);

		foreach(UserSetting::$tos as $version => $effectiveAt) {

			if($effectiveAt <= $date) {
				$current = $version;
			}

		}

		return $current;

	}

	public static function getLatestVersion(): int {

		return array_key_last(UserSetting::$tos);

	}

	/**
	 * La version que la fenêtre présente : la dernière déclarée hors de `UserSetting::$tosWithoutWindow`.
	 */
	public static function getWindowVersion(): int {

		return max(array_diff(array_keys(UserSetting::$tos), UserSetting::$tosWithoutWindow));

	}

	public static function getWindowEffectiveAt(): string {

		return UserSetting::$tos[self::getWindowVersion()];

	}

	/**
	 * La version que présente `cgu.pdf` : la dernière déclarée une fois la fenêtre ouverte, la version en
	 * vigueur tant que le nouveau texte n'est pas en ligne.
	 */
	public static function getPublishedVersion(): int {

		if(self::$popup) {
			return self::getLatestVersion();
		} else {
			return self::getCurrentVersion();
		}

	}

	/**
	 * Ce que ce compte a à accepter : `ANNOUNCED` pour une version pas encore en vigueur, `EFFECTIVE` pour
	 * une version en vigueur, NULL s'il n'a rien à accepter. « Plus tard » n'y change rien : il écarte la
	 * fenêtre, pas l'acceptation, et « J'accepte » cliqué après lui s'enregistre encore.
	 */
	public static function getPending(User $eUser): ?string {

		if(
			self::$popup === FALSE or
			$eUser->empty() or
			ConnectionLib::isLoggedExternal()
		) {
			return NULL;
		}

		$versions = Tos::model()
			->whereUser($eUser)
			->getColumn('version');

		// Une version acceptée plus récente que celle de la fenêtre la contient
		if(
			$versions === [] or
			max($versions) >= self::getWindowVersion()
		) {
			return NULL;
		}

		if(self::getWindowVersion() <= self::getCurrentVersion()) {
			return self::EFFECTIVE;
		} else {
			return self::ANNOUNCED;
		}

	}

	/**
	 * Appelée à chaque écran : une version en vigueur s'accepte tacitement, puis se présente une fois
	 * dans la fenêtre, et une version annoncée se présente tant que « Plus tard » ne l'a pas écartée pour
	 * la session. Rend ce que la fenêtre doit présenter, `ANNOUNCED`, `EFFECTIVE` ou NULL.
	 *
	 * L'écran qui enregistre la tacite ne sait pas toujours ouvrir la fenêtre (une action ajax, une
	 * boutique, la caisse) : `EFFECTIVE` reste donc rendu tant que la fenêtre ne l'a pas consommé
	 * (`consumeTacit()`), et elle s'ouvre au premier écran qui porte son déclencheur.
	 */
	public static function acceptOnUse(User $eUser): ?string {

		if(self::isInSession(self::SESSION_REFUSED)) {
			return NULL;
		}

		if(self::isInSession(self::SESSION_TACIT)) {
			return self::EFFECTIVE;
		}

		$pending = self::getPending($eUser);

		if($pending === self::EFFECTIVE) {
			self::accept($eUser, self::getWindowVersion(), Tos::TACIT);
			\session\SessionLib::set(self::SESSION_TACIT, self::getWindowVersion());
			return self::EFFECTIVE;
		}

		// Seule une version annoncée se reporte : après son entrée en vigueur, une session ouverte avant doit l'accepter en continuant
		if(self::isInSession(self::SESSION_LATER)) {
			return NULL;
		}

		return $pending;

	}

	public static function postpone(): void {

		\session\SessionLib::set(self::SESSION_LATER, self::getWindowVersion());

	}

	public static function refuse(): void {

		\session\SessionLib::set(self::SESSION_REFUSED, self::getWindowVersion());

	}

	/**
	 * La fenêtre qui présente une version acceptée tacitement ne s'ouvre qu'une fois : rend vrai et retire
	 * la clé si elle porte la dernière version.
	 */
	public static function consumeTacit(): bool {

		if(self::isInSession(self::SESSION_TACIT) === FALSE) {
			return FALSE;
		}

		\session\SessionLib::delete(self::SESSION_TACIT);

		return TRUE;

	}

	private static function isInSession(string $key): bool {

		return (
			\session\SessionLib::exists($key) and
			\session\SessionLib::get($key) === self::getWindowVersion()
		);

	}

	/**
	 * Une version quelconque, en vigueur ou non : c'est ce qui sépare un compte engagé envers
	 * Ouvretaferme d'un compte qui n'a encore rien accepté.
	 */
	public static function hasAccepted(User $eUser): bool {

		return Tos::model()
			->whereUser($eUser)
			->exists();

	}

	/**
	 * La version publiée, en vigueur ou non : c'est son texte que la case de l'inscription présente, et un
	 * compte neuf n'a pas à lire ce qui change par rapport à une version qu'il n'a pas vue.
	 */
	public static function acceptOnSignUp(User $eUser): void {

		self::accept($eUser, self::getPublishedVersion(), Tos::SIGNUP);

	}

	/**
	 * Un compte qui entre dans une structure, qu'il la crée ou qu'il y soit invité, utilise l'outil :
	 * s'il n'a jamais rien accepté, il accepte ici la version publiée, comme à l'inscription, que le
	 * parcours ait montré la case ou non.
	 */
	public static function acceptOnStructure(User $eUser): void {

		$eUser->expects(['id']);

		if(self::hasAccepted($eUser) === FALSE) {
			self::accept($eUser, self::getPublishedVersion(), Tos::SIGNUP);
		}

	}

	/**
	 * La même règle, appliquée après coup à un compte entré dans une structure avant qu'elle n'existe :
	 * la version en vigueur à son entrée, datée de son entrée. Seule la reprise
	 * de `migration/2026-10-01-cgu-membres-invites.md` l'appelle, son script se récupère par git.
	 */
	public static function acceptOnStructureAt(User $eUser, string $joinedAt): void {

		$eUser->expects(['id']);

		if(self::hasAccepted($eUser) === FALSE) {
			self::accept($eUser, self::getVersionAt(substr($joinedAt, 0, 10)), Tos::SIGNUP, $joinedAt);
		}

	}

	/**
	 * La version acceptée est celle que la fenêtre présente, en vigueur ou non.
	 */
	public static function acceptWindow(User $eUser): void {

		self::accept($eUser, self::getWindowVersion(), Tos::EXPLICIT);

	}

	/**
	 * Vrai quand l'écran qui envoie un fichier à une IA doit dire que cet envoi accepte les dernières versions des
	 * CGU et des CGV : la dernière des CGU nomme Anthropic (`UserSetting::TOS_FEATURE`), son texte est en ligne, et
	 * ce compte ne l'a pas encore acceptée, ou n'a pas accepté la dernière des CGV pour la structure connectée.
	 * Une connexion en tant qu'un autre compte n'engage ni ce compte ni sa structure.
	 *
	 * La structure est celle de l'écran, que toutes les pages qui envoient à l'IA connectent.
	 */
	public static function isPendingForFeature(User $eUser): bool {

		if(self::isFeatureSilent($eUser)) {
			return FALSE;
		}

		return self::isPending($eUser, \structure\Structure::getConnected());

	}

	private static function isPending(User $eUser, \structure\Structure $eStructure): bool {

		return (
			self::hasAcceptedLatest($eUser) === FALSE or
			\structure\TermsLib::hasAcceptedLatest($eStructure, $eUser) === FALSE
		);

	}

	/**
	 * Le même constat pour le compte qui a créé une clé d'API ou autorisé une application : l'appel ne charge
	 * aucun écran et connecte le compte d'API pour une clé, la structure et le compte se passent donc en argument. Aucune
	 * session ne se tient derrière un appel, d'où l'absence de garde sur une connexion en tant qu'un autre compte.
	 */
	public static function isPendingForApi(User $eUser, \structure\Structure $eStructure): bool {

		if(
			self::$feature === FALSE or
			self::$popup === FALSE or
			$eUser->empty()
		) {
			return FALSE;
		}

		return self::isPending($eUser, $eStructure);

	}

	/**
	 * L'envoi d'un fichier qu'une IA peut lire, depuis l'écran `$feature` (`Tos::PROOF`…) : il accepte ce que
	 * l'écran vient de citer, la dernière version des CGU et celle des CGV pour la structure connectée, toutes
	 * deux au nom du compte, chacune si elle manque. Appelée par l'action qui reçoit le fichier, ou, pour un envoi
	 * qui part sans écran (`Tos::PROOF_EMAIL`, `Tos::PROOF_API`), par celle qui donne l'adresse ou crée la clé,
	 * jamais au clic qui ne fait encore rien partir.
	 */
	public static function acceptOnFeature(User $eUser, string $feature): void {

		if(self::isFeatureSilent($eUser)) {
			return;
		}

		if(self::hasAcceptedLatest($eUser) === FALSE) {
			self::accept($eUser, self::getLatestVersion(), Tos::FEATURE, feature: $feature);
		}

		$eStructure = \structure\Structure::getConnected();

		if(\structure\TermsLib::hasAcceptedLatest($eStructure, $eUser) === FALSE) {
			\structure\TermsLib::accept($eStructure, $eUser);
		}

	}

	/**
	 * La souscription d'une offre accepte les CGV par sa case (`\structure\TermsLib::acceptFromInput()`) et cite
	 * les CGU à côté : elle accepte ici leur dernière version au nom du compte, si son texte est en ligne. Une
	 * connexion en tant qu'un autre compte n'engage pas ce compte.
	 */
	public static function acceptOnSubscription(User $eUser): void {

		if(
			self::$popup === FALSE or
			$eUser->empty() or
			ConnectionLib::isLoggedExternal()
		) {
			return;
		}

		if(self::hasAcceptedLatest($eUser) === FALSE) {
			self::accept($eUser, self::getLatestVersion(), Tos::SUBSCRIPTION);
		}

	}

	/**
	 * Le compte d'API (`UserSetting::$apiUserId`) n'est personne : ce qu'un appel envoie engage le créateur de
	 * la clé, que l'API vérifie elle-même (`isPendingForApi()`).
	 */
	private static function isFeatureSilent(User $eUser): bool {

		return (
			self::$feature === FALSE or
			self::$popup === FALSE or
			$eUser->empty() or
			$eUser['id'] === UserSetting::$apiUserId or
			ConnectionLib::isLoggedExternal()
		);

	}

	private static function hasAcceptedLatest(User $eUser): bool {

		return Tos::model()
			->whereUser($eUser)
			->whereVersion(self::getLatestVersion())
			->exists();

	}

	private static function accept(User $eUser, int $version, string $mode, ?string $acceptedAt = NULL, ?string $feature = NULL): void {

		$eUser->expects(['id']);

		$eTos = new Tos([
			'user' => $eUser,
			'version' => $version,
			'mode' => $mode,
			'feature' => $feature
		]);

		if($acceptedAt !== NULL) {
			$eTos['acceptedAt'] = $acceptedAt;
		}

		// Deux onglets peuvent accepter la même version : le second n'a rien à ajouter
		Tos::model()
			->option('add-ignore')
			->insert($eTos);

	}

	public static function deleteByUser(User $eUser): void {

		Tos::model()
			->whereUser($eUser)
			->delete();

	}

}
?>
