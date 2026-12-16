<?php
namespace session;
/**
 * Session package
 */
class SessionLib {

	use \Notifiable;

	/**
	 * Session content max length
	 *
	 */
	const MAX_LENGTH = 16384;

	/**
	 * Session lifetime
	 *
	 * @var int
	 */
	const LIFETIME = 10800;

	/**
	 * Timeout before session regeneration
	 *
	 * @var int
	 */
	const REGENERATION = 900;

	/**
	 * Valeur de l'attribut `SameSite` des cookies d'authentification.
	 *
	 * `Lax` laisse le cookie partir avec une navigation venue d'un autre site, ce dont le produit a
	 * besoin (les liens des courriels ouvrent des pages authentifiées), et le retient sur les
	 * requêtes de fond, qui sont la matière d'une attaque CSRF.
	 */
	const COOKIE_SAMESITE = 'Lax';

	/**
	 * Les méthodes HTTP qui ne changent rien, et que `checkOrigin()` laisse donc passer.
	 */
	const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

	/**
	 * Le cookie que pose le shell avant de rendre une adresse à la navigation du navigateur : la
	 * requête qui le porte est servie sans shell, sous le cookie de session, et le navigateur suit
	 * lui-même ses redirections, vers un autre hôte comprises.
	 */
	const TAB_PASS = 'tabpass';

	/**
	 * La valeur que prend `TAB_PASS` sur un fichier en pièce jointe, que le navigateur enregistre sans
	 * quitter le shell : celui-ci la lit et revient à la page d'où l'on venait.
	 */
	const TAB_PASS_ATTACHMENT = 'attachment';

	private static string $content = ''; // Session content
	private static bool $regenerate = FALSE; // Must we regenerate session ?
	private static bool $tab = FALSE;
	private static bool $tabEnabled = FALSE;

	protected static ?\Cache $cache = NULL;
	protected static string $cachePrefix = 'session-';

	/**
	 * Has session been regenerated ?
	 *
	 * @return bool
	 */
	public static function isRegenerated(): bool {
		return self::$regenerate;
	}

	/**
	 * Is a session opened ?
	 *
	 * En CLI il n'y en a jamais et il n'en faut pas : les écritures y sont acceptées.
	 */
	public static function isInitialized(): bool {

		if(\Route::getRequestedWith() === 'cli') {
			return TRUE;
		}

		return isset($_SESSION);

	}

	/**
	 * Rend le processus sans session, pour la passe de tests : une écriture de session faite en ligne de commande
	 * crée `$_SESSION` sans cookie ni identifiant, et la classe de test suivante, qui joue une requête sans session,
	 * en hériterait.
	 */
	public static function reset(): void {

		// PHP_SAPI vient du processus et non de la requête, comme pour Clock::set()
		if(LIME_ENV !== ENV_DEV or PHP_SAPI !== 'cli' or \Route::getRequestedWith() !== 'cli') {
			throw new \Exception('Session can only be reset by a test');
		}

		unset($_SESSION);

	}

	public static function isTab(): bool {
		return self::$tab;
	}

	/**
	 * Appelé par le `secret.c.php` d'un poste, et par les seuls tests qui éprouvent le mécanisme :
	 * l'identité par onglet ne s'ouvre que sur la machine qui l'a demandée.
	 */
	public static function setTabEnabled(bool $tabEnabled): void {
		self::$tabEnabled = $tabEnabled;
	}

	public static function isTabEnabled(): bool {
		return (LIME_ENV === ENV_DEV and self::$tabEnabled);
	}

	/**
	 * `NULL` : la requête suit le cookie. `''` : l'onglet demande une session neuve. Un identifiant mal
	 * formé vaut une demande de session neuve, `session_id()` levant sur un caractère hors de son
	 * alphabet ; un identifiant bien formé mais mort est remplacé par `use_strict_mode`.
	 *
	 * L'en-tête passe avant le champ : seul `Ajax.Query` le pose, alors que le champ peut venir de
	 * n'importe quel formulaire de la page.
	 */
	public static function getTabSid(): ?string {

		if(self::isTabEnabled() === FALSE) {
			return NULL;
		}

		$sid = SERVER('HTTP_X_SESSION_TAB', '?string') ?? self::getTabSidPosted();

		if($sid === NULL) {
			return NULL;
		}

		return (preg_match('/^[0-9a-f]+$/', $sid) === 1) ? $sid : '';

	}

	/**
	 * Le champ qu'`Ajax.Tab` ajoute, à l'envoi, à un formulaire posté hors ajax : la navigation qui
	 * suit ne peut pas porter d'en-tête. `$_POST` ne se remplit que sur un `POST`, donc un formulaire
	 * en `GET` ou une adresse qui citerait le champ n'atteignent rien ici.
	 */
	private static function getTabSidPosted(): ?string {

		if(self::isTabEnabled() === FALSE) {
			return NULL;
		}

		return POST('x-session-tab', '?string');

	}

	/**
	 * Le domaine des cookies d'authentification posés en réponse à la requête : celui du site, ses
	 * sous-domaines compris, ou rien pour un hôte déclaré par `Lime::setSessionHosts()`, dont le cookie
	 * ne vaut alors que pour lui. L'hôte est celui du vhost, jamais l'en-tête `Host`, que le client écrit.
	 */
	public static function getCookieDomain(?string $host = NULL): string {

		if(\Lime::isSessionHost($host ?? \Lime::getServerName())) {
			return '';
		}

		return '.'.\Lime::getDomain();

	}

	/**
	 * Le nom d'un cookie d'authentification. Sur un hôte déclaré servi en https, il prend le préfixe
	 * `__Host-`, que le navigateur n'accepte que d'un cookie posé par l'hôte même, sans `Domain`, en
	 * `Secure` et sur `/` : une page d'un autre sous-domaine du site, qui peut poser un cookie pour tout
	 * le domaine, ne peut pas en poser un de ce nom. En http, le navigateur refuse le préfixe faute de
	 * `Secure`, et le nom reste nu.
	 */
	public static function getCookieName(string $name, ?string $host = NULL): string {

		if(
			\Lime::isSessionHost($host ?? \Lime::getServerName()) and
			\Lime::getProtocol() === 'https'
		) {
			return '__Host-'.$name;
		}

		return $name;

	}

	/**
	 * Init session
	 *
	 */
	public static function init(?string $domain = NULL, ?string $path = NULL): void {

		if(isset($_SESSION) === FALSE) {

			$tabSid = self::getTabSid();
			self::$tab = ($tabSid !== NULL);

			if($tabSid === NULL and self::needsTabShell()) {
				header('Cache-Control: no-store');
				throw new \DataAction(self::getTabShell());
			}

			self::answerTabPass();

			session_set_save_handler(new SessionHandler());

			register_shutdown_function('session_write_close');

			if($domain === NULL or $path === NULL) {
				$domain = self::getCookieDomain();
				$path = '/';

			}

			session_set_cookie_params([
				'lifetime' => 0,
				'path' => $path,
				'domain' => $domain,
				// L'URL configurée du site, et non `$_SERVER['HTTPS']`, que la terminaison TLS d'un
				// proxy laisse vide alors que le visiteur est bien en HTTPS : le cookie repartirait
				// en clair en production
				'secure' => (\Lime::getProtocol() === 'https'),
				'httponly' => TRUE,
				'samesite' => static::COOKIE_SAMESITE,
			]);

			session_name(self::getCookieName('session'.LIME_ENV));

			\dev\ErrorPhpLib::createExceptionFromError(TRUE);

				if(self::$tab) {

					if($tabSid !== '') {
						session_id($tabSid);
					}

					// Sans `use_cookies` à 0, PHP émettrait le cookie du navigateur avec l'identifiant de
					// l'onglet, et tous les autres onglets passeraient sous ce compte
					session_start(['use_strict_mode' => TRUE, 'use_cookies' => 0]);
					self::sendTabSid();

				} else {
					session_start(['use_strict_mode' => TRUE]);
				}

			\dev\ErrorPhpLib::createExceptionFromError(FALSE);

			// Après l'ouverture, et pas avant : le refus rend la page d'erreur, qui rejoue le
			// constructeur de page et repasse donc ici. `$_SESSION` posé, la garde au-dessus ferme
			// ce second tour ; refuser avant l'ouverture bouclerait jusqu'à épuiser la mémoire
			self::checkOrigin();

		}

		$time = \Clock::machine();

		try {
			self::$regenerate = (self::get('regenerate') <= $time);
		}
		catch(\Exception $e) {
			self::$regenerate = TRUE;
		}

		if(self::$regenerate) {

			self::set('regenerate', $time + self::REGENERATION * 2);
			self::refreshCookie();

		}

	}

	/**
	 * Refuse une écriture dont l'origine n'est pas la page qui l'a servie.
	 *
	 * Le cookie de session est en `SameSite=Lax`, qui raisonne par site, pas par hôte, et il porte sur
	 * `.<domaine>` : un sous-domaine du parc peut donc poster vers l'application avec le cookie de sa
	 * victime, et Lax ne le voit pas. L'origine, elle, porte l'hôte exact. Le produit n'a pas de jeton
	 * anti-CSRF : ce contrôle en tient lieu, avec la règle qu'une écriture se déclare en `->post()`.
	 *
	 * Le contrôle se compare à l'hôte de la requête et non à celui du site : un site vitrine est
	 * servi sur le domaine de sa structure (`main/website/page/public.p.php`), et son
	 * formulaire de contact poste chez lui. `Host` vient du client, comme `Origin`, mais un
	 * navigateur ne laisse choisir ni l'un ni l'autre, et c'est le navigateur de la victime qui fait
	 * une attaque CSRF.
	 *
	 * Trois conditions, et l'ordre des lectures n'a pas d'importance :
	 *
	 * - la méthode écrit. `GET`, `HEAD` et `OPTIONS` sont listées plutôt que les autres, pour qu'une
	 *   méthode inconnue soit contrôlée au lieu d'être oubliée.
	 * - la requête emporte de quoi agir au nom de quelqu'un : un cookie de session, ou, en dev, la
	 *   session d'un onglet (`getTabSid()`). Un webhook (Stripe, Brevo, Mailjet, le retour d'un
	 *   prestataire de paiement) ne porte ni l'un ni l'autre, et traverse donc sans que rien n'ait à
	 *   le déclarer.
	 * - l'origine est étrangère, ou absente d'une requête qu'aucun script du site n'a envoyée
	 *   (`isSentByScript()`) alors qu'elle agirait pour un compte (`hasAccount()`). Un navigateur
	 *   actuel l'envoie sur toute requête qui écrit ; un ancien, ou un intermédiaire qui la retire,
	 *   non, et une origine absente qui passerait laisserait alors un sous-domaine du parc poster par
	 *   un formulaire. Un formulaire posté sans ajax (déconnexion, consentement OAuth, imports de
	 *   fichier) ne porte que l'origine : sous un compte, il est refusé par un navigateur qui ne
	 *   l'envoie pas.
	 *
	 * Sauf pour une requête en session d'onglet dont le corps porte le champ de `getTabSidPosted()`,
	 * même quand l'en-tête l'emporte : un formulaire se poste depuis n'importe quelle page, y compris
	 * d'un autre port du même hôte, et le seul témoin qu'il vient de celle qui détient l'identifiant
	 * est l'origine. Elle est donc exigée, égale au protocole du site suivi de l'hôte de la
	 * requête, port compris.
	 */
	private static function checkOrigin(): void {

		if(in_array(\Route::getRequestMethod(), self::SAFE_METHODS, TRUE)) {
			return;
		}

		$origin = SERVER('HTTP_ORIGIN', '?string');

		if(
			self::$tab and
			self::getTabSidPosted() !== NULL
		) {

			$expected = \Lime::getProtocol().'://'.SERVER('HTTP_HOST');

			if($origin !== $expected) {
				throw new \NotAllowedAction('Origin '.($origin ?? 'missing').' does not match '.$expected.' for a tab session posted in the body');
			}

			return;

		}

		// Sans cookie de session ni cookie `autologin`, une origine étrangère ne trouve aucun compte à
		// détourner. Le cookie `autologin` reconnecte dans la même requête, et `SameSite=Lax` le laisse
		// partir depuis tout sous-domaine du site, qui est le même site pour le navigateur. Sur un hôte
		// déclaré, une connexion postée d'ailleurs ouvrirait le compte d'un tiers dans le navigateur
		// du visiteur.
		$exposed = (
			cookie_exists(session_name()) or
			cookie_exists(self::getCookieName('autologin')) or
			self::$tab or
			\Lime::isSessionHost(\Lime::getServerName())
		);

		if($exposed === FALSE) {
			return;
		}

		if(self::isForeignOrigin()) {
			throw new \NotAllowedAction('Origin '.$origin.' does not match host '.SERVER('HTTP_HOST'));
		}

		if(
			$origin === NULL and
			self::hasAccount() and
			self::isSentByScript() === FALSE
		) {
			throw new \NotAllowedAction('Origin missing on a write that no script of the site sent');
		}

	}

	/**
	 * Une requête qui agirait pour un compte : la session en porte un, ou le cookie `autologin` va en
	 * ouvrir un dans cette même requête. Une session sans compte reste hors du refus d'une origine
	 * absente, parce qu'un client de l'API en reçoit une comme tout visiteur, la renvoie à chaque
	 * appel s'il garde ses cookies, et n'envoie ni origine ni en-tête de script.
	 */
	private static function hasAccount(): bool {

		return (
			self::exists('user') or
			cookie_exists(self::getCookieName('autologin'))
		);

	}

	/**
	 * Une requête qui porte un en-tête que seul un script de sa propre origine peut poser :
	 * `x-requested-with`, que pose `Ajax.Query`, ou celui d'une session d'onglet, la seule qui reste
	 * ici, celle tirée du corps ayant été jugée plus haut. Un formulaire n'écrit aucun en-tête, et un
	 * script d'une autre origine qui en écrit un déclenche une demande préalable que le serveur
	 * n'accorde à personne.
	 */
	private static function isSentByScript(): bool {

		return (
			server_exists('HTTP_X_REQUESTED_WITH') or
			self::$tab
		);

	}

	/**
	 * Une requête qui écrit, portée par l'origine d'un autre hôte que le sien. `Origin: null`, qu'un
	 * navigateur envoie pour une origine opaque (iframe isolée, redirection entre sites), n'a pas d'hôte
	 * et compte pour étrangère. Une origine absente n'en est pas une : aucun navigateur ne l'omet sur une
	 * méthode qui écrit, et un client hors navigateur n'emporte pas les cookies d'un visiteur.
	 */
	private static function isForeignOrigin(): bool {

		if(in_array(\Route::getRequestMethod(), self::SAFE_METHODS, TRUE)) {
			return FALSE;
		}

		$origin = SERVER('HTTP_ORIGIN', '?string');

		if($origin === NULL) {
			return FALSE;
		}

		return (parse_url($origin, PHP_URL_HOST) !== parse_url('http://'.SERVER('HTTP_HOST'), PHP_URL_HOST));

	}

	/**
	 * Réécrit le cookie de session avec ses attributs, sans changer sa valeur.
	 *
	 * Le navigateur n'envoie qu'un nom et une valeur : le serveur ne peut pas savoir quels attributs
	 * porte le cookie qu'il reçoit. Une session ouverte avant que ces attributs existent garderait
	 * donc un cookie lisible en JavaScript aussi longtemps qu'elle dure, et une session active se
	 * prolonge sans fin. La réécriture se fait avec le rafraîchissement déjà espacé par
	 * `REGENERATION`, ce qui borne la bascule du parc à une demi-heure pour un en-tête de plus toutes
	 * les demi-heures.
	 *
	 * Elle ne vise que le cookie venu du client : quand il n'en portait pas, PHP vient d'en émettre
	 * un avec ses attributs, et le réécrire enverrait deux fois le même en-tête.
	 */
	private static function refreshCookie(): void {

		if(COOKIE(session_name()) !== session_id()) {
			return;
		}

		$params = session_get_cookie_params();

		setcookie(session_name(), session_id(), [
			'expires' => 0,
			'path' => $params['path'],
			'domain' => $params['domain'],
			'secure' => $params['secure'],
			'httponly' => $params['httponly'],
			'samesite' => $params['samesite'],
		]);

	}

	/**
	 * Donne un nouvel identifiant à la session en cours, en lui gardant son contenu.
	 *
	 * À appeler chaque fois que le niveau de privilège change. Sans cela, un identifiant choisi par un
	 * tiers et posé chez la victime avant qu'elle se connecte devient, à sa connexion, une session
	 * authentifiée que le tiers possède déjà. `session.use_strict_mode` refuse un identifiant inconnu,
	 * pas celui d'une session anonyme que le tiers a ouverte lui-même avant de le poser.
	 *
	 * L'ancien identifiant est détruit plutôt qu'abandonné : abandonné, il resterait valable jusqu'à
	 * `LIFETIME`, et le vol qu'on vient d'annuler redeviendrait bon pendant trois heures.
	 */
	public static function regenerate(): void {

		// Pas de session en CLI : rien à régénérer, et session_regenerate_id() y lèverait. $_SESSION
		// ne le dit pas, une écriture par set() suffit à le faire exister sans session ouverte.
		if(session_status() !== PHP_SESSION_ACTIVE) {
			return;
		}

		session_regenerate_id(TRUE);

		// L'onglet ne reçoit pas de cookie : sans l'en-tête, il rejouerait l'identifiant détruit
		if(self::$tab) {
			self::sendTabSid();
		}

	}

	private static function sendTabSid(): void {
		header('x-session-tab: '.session_id());
	}

	/**
	 * Un chargement complet dans un navigateur dont les onglets ont chacun leur session : la page part
	 * sans en-tête, et rendue telle quelle elle le serait sous le cookie. Le shell relit l'identifiant
	 * de l'onglet et rejoue la même adresse avec lui.
	 *
	 * Seule une navigation le reçoit, page ou cadre : une image ou un script le recevrait à la place de
	 * son contenu, et un lien `download` l'enregistrerait comme fichier. Le navigateur pose
	 * `Upgrade-Insecure-Requests` sur toute navigation, quelle que soit l'origine, alors qu'il n'envoie
	 * `Sec-Fetch-Dest` qu'à une origine sûre, https ou localhost. Un cadre passe par le shell comme
	 * une page parce qu'il partage le `sessionStorage` de son onglet : servi sans lui, il le serait
	 * sous le compte du cookie et non sous celui de l'onglet qui l'affiche.
	 */
	private static function needsTabShell(): bool {

		if(self::isTabEnabled() === FALSE) {
			return FALSE;
		}

		return (
			\Route::getRequestedWith() === 'http' and
			\Route::getRequestMethod() === 'GET' and
			SERVER('HTTP_UPGRADE_INSECURE_REQUESTS') === '1' and
			cookie_exists('tabidentity') and
			self::hasTabPass() === FALSE
		);

	}

	/**
	 * Le passage nomme le chemin exact que le shell a rejoué, et ne vaut que pour lui. Le navigateur
	 * le joint à toute adresse de ce chemin et de ceux qui sont en dessous, et à toute navigation
	 * de ses onglets : un passage qui vaudrait par sa seule présence servirait sans shell, donc sous
	 * le cookie, le cadre ou la page d'un onglet qui a sa propre session, le temps que la réponse
	 * rejouée l'efface. Il reste ouvert à la même adresse exacte demandée au même instant par un
	 * autre onglet.
	 *
	 * PHP rend la valeur décodée une fois, et le shell l'encode depuis `location.pathname`, que le
	 * navigateur garde dans la forme de `REQUEST_URI`.
	 */
	private static function hasTabPass(): bool {

		$pass = COOKIE(self::TAB_PASS, '?string');

		return ($pass !== NULL and $pass === self::getTabPassPath());

	}

	private static function getTabPassPath(): string {
		return parse_url(SERVER('REQUEST_URI', 'string', ''), PHP_URL_PATH) ?? '/';
	}

	/**
	 * Le passage ne vaut que pour la navigation que le shell vient de lancer : laissé au navigateur,
	 * il servirait sans shell la navigation suivante de la même adresse, peut-être celle d'un onglet
	 * qui a sa propre session. Il s'efface donc à la réponse, sauf sur un fichier en pièce jointe, où
	 * il prend `TAB_PASS_ATTACHMENT`.
	 *
	 * La réponse ne se connaît qu'à sa première sortie, d'où le tampon : PHP n'envoie les en-têtes
	 * qu'après ce premier appel, une redirection sans corps comprise. Le chemin est celui que le
	 * shell a donné au cookie, sans quoi le navigateur ne le reconnaîtrait pas ; `setcookie()` lève
	 * sur `,` et `;`, qu'un chemin peut porter en dessous de celui du cookie (`/a` part vers `/a/b,c`).
	 */
	private static function answerTabPass(): void {

		if(self::isTabEnabled() === FALSE) {
			return;
		}

		// Un passage posé pour un chemin au-dessus n'est pas à cette requête : l'effacer ici, à son propre chemin, ne retirerait rien
		if(
			self::hasTabPass() === FALSE or
			\Route::getRequestedWith() === 'cli'
		) {
			return;
		}

		$path = self::getTabPassPath();

		if(strpbrk($path, ',;') !== FALSE) {
			return;
		}

		ob_start(function(string $buffer, int $phase) use($path): string {

			if(($phase & PHP_OUTPUT_HANDLER_START) !== 0) {

				$attachment = self::isAttachment(headers_list());

				// L'effacement part en `HttpOnly`, qui remplace aussi un cookie posé par JavaScript ; la valeur d'une pièce jointe doit rester lisible du shell
				setcookie(self::TAB_PASS, $attachment ? self::TAB_PASS_ATTACHMENT : '', [
					'expires' => $attachment ? \Clock::timestamp() + 10 : 1,
					'path' => $path,
					'secure' => (\Lime::getProtocol() === 'https'),
					'httponly' => ($attachment === FALSE),
					'samesite' => 'Lax',
				]);

			}

			return $buffer;

		});

	}

	private static function isAttachment(array $headers): bool {

		return array_any($headers, fn(string $header) => preg_match('/^content-disposition:\s*attachment/i', $header) === 1);

	}

	private static function getTabShell(): string {

		return <<<'HTML'
<!DOCTYPE html>
<html><head><meta charset="utf-8"><title></title></head><body><script>
(async () => {

	const key = 'session-tab';

	const stop = () => {
		const link = document.createElement('a');
		link.href = location.href;
		link.textContent = location.href;
		document.body.replaceChildren(link);
	};

	// Un onglet sans session à lui suit le cookie du navigateur : un nouvel onglet, ou celui qu'on vient de déconnecter
	let sid = null;

	try {
		sid = sessionStorage.getItem(key);
	} catch(e) {
	}

	// Sous le cookie, le navigateur rend la même page que fetch(), joue la requête une seule fois et suit une redirection vers un autre hôte, où fetch() échoue au préflight
	if(sid === null) {

		// Un chemin que l'attribut path ne peut pas porter : document.cookie le couperait, et setcookie() lève sur l'effacement
		if(/[,;]/.test(location.pathname)) {
			stop();
			return;
		}

		// Le passage nomme son chemin : le serveur ne le reconnait qu'à cette adresse exacte, et non aux adresses en dessous, que le navigateur lui joint aussi
		const pass = 'tabpass=' + encodeURIComponent(location.pathname);

		// Un passage déjà posé que le serveur n'a pas reçu ramènerait ce shell sur la même adresse, sans fin
		if(document.cookie.split('; ').includes(pass)) {
			stop();
			return;
		}

		// Lax et non Strict : location.reload() garde l'initiateur de la navigation d'origine, et une page ouverte depuis un autre site ne renverrait pas un cookie Strict
		document.cookie = pass + '; path=' + location.pathname + '; max-age=10; samesite=lax';

		// Un cookie refusé ramènerait ce shell sur la même adresse, sans fin
		if(document.cookie.split('; ').includes(pass) === false) {
			stop();
			return;
		}

		// replace() vers la même adresse, quand elle porte un fragment, resterait dans le document sans rien demander au serveur
		location.reload();

		// Une pièce jointe s'enregistre sans quitter ce shell, ce que le serveur dit par le cookie : on revient alors à la page d'où l'on venait
		const wait = setInterval(() => {

			const cookies = document.cookie.split('; ');

			if(cookies.includes('tabpass=attachment')) {
				clearInterval(wait);
				document.cookie = 'tabpass=; path=' + location.pathname + '; max-age=0';
				history.back();
			} else if(cookies.includes(pass) === false) {
				clearInterval(wait);
			}

		}, 100);

		return;

	}

	// fetch() brut : la page n'a encore chargé ni lime.js ni Ajax.Query, et ce n'est qu'un GET
	let response;

	try {
		response = await fetch(location.href, {headers: {'x-session-tab': sid}, cache: 'no-store'});
	} catch(e) {
		stop();
		return;
	}

	// Une réponse d'une autre origine ne s'écrit pas dans cette page, qui garderait l'origine de la première adresse
	if(response.type !== 'basic') {
		stop();
		return;
	}

	const next = response.headers.get('x-session-tab');

	// Sans l'en-tête, la réponse n'a pas été vue comme celle d'un onglet : l'écrire relancerait ce shell sans fin
	if(next === null) {
		stop();
		return;
	}

	try {
		sessionStorage.setItem(key, next);
	} catch(e) {
		// Sans stockage, l'onglet suivra le cookie au prochain chargement
	}

	if(response.redirected) {
		history.replaceState(null, '', response.url);
	}

	const type = response.headers.get('content-type') ?? '';
	const disposition = response.headers.get('content-disposition') ?? '';

	if(type.startsWith('text/html') && disposition.startsWith('attachment') === false) {
		const html = await response.text();
		document.open();
		document.write(html);
		document.close();
		return;
	}

	const url = URL.createObjectURL(await response.blob());

	if(disposition.startsWith('attachment')) {
		const link = document.createElement('a');
		link.href = url;
		link.download = decodeURIComponent((disposition.match(/filename\*=UTF-8''([^;]+)/i) ?? disposition.match(/filename="([^"]+)"/) ?? [null, ''])[1]);
		document.body.append(link);
		link.click();
		history.back();
	} else {
		location.replace(url);
	}

})();
</script></body></html>
HTML;

	}

	/**
	 * Oublie une session, de la base comme du cache.
	 *
	 * Le gestionnaire l'appelle à la régénération et à `session_destroy()` ; il ne peut pas descendre
	 * sur `deleteSession()`, qui est protégée.
	 */
	public static function destroy(string $sid): bool {

		self::deleteSession($sid);

		return TRUE;

	}

	/**
	 * Change a value in the session
	 */
	public static function set(string $name, $value): void {

		self::validate();

		$_SESSION['data'][$name] = is_object($value) ? clone $value : $value;

	}

	public static function createSid(): string {

		$strong = TRUE;
		return bin2hex(openssl_random_pseudo_bytes(11, $strong));

	}

	/**
	 * Get a value in the session
	 */
	public static function get(string $name) {

		if(self::exists($name)) {
			$value = $_SESSION['data'][$name];
			return is_object($value) ? clone $value : $value;
		} else {
			throw new \Exception('Cannot find the session key \''.$name.'\'');
		}

	}

	/**
	 * Check if a value exists in the session
	 */
	public static function exists(string $name): bool {

		self::validate();

		if(isset($_SESSION['data'])) {
			return array_key_exists($name, $_SESSION['data']);
		} else {
			return FALSE;
		}

	}

	/**
	 * Unset a value in the session
	 */
	public static function delete(string $name): void {

		self::validate();

		unset($_SESSION['data'][$name]);

	}

	/**
	 * Delete all values in the session
	 *
	 */
	public static function clean(): void {

		self::validate();

		$_SESSION['data'] = [];

	}

	/**
	 * Checks if there is currently a valid session opened
	 */
	protected static function validate(): void {

		if(self::isInitialized() === FALSE) {
			throw new \Exception("No session initialized");
		}

	}

	/**
	 * Create a new session with current content
	 */
	protected static function createSession(string $sid): bool {

		$eSession = new Session([
			'sid' => $sid,
			'content' => self::$content,
		]);

		$affected = Session::model()
			->option('add-ignore')
			->insert($eSession);

		if($affected > 0) {

			self::notify('create', $sid);

			self::getCache()->set(self::$cachePrefix.$sid, self::$content, self::REGENERATION * 2);
			return TRUE;

		} else {
			return FALSE;

		}

	}

	/**
	 * Delete current session but do not remove the current content
	 */
	protected static function deleteSession(string $sid): void {

		$affected = Session::model()
			->whereSid($sid)
			->delete();

		self::getCache()->delete(self::$cachePrefix.$sid);

		if($affected > 0) {
			self::notify('delete', $sid);
		}

	}

	/**
	 * L'identifiant désigne-t-il une session encore vivante ? `session.use_strict_mode` le demande au
	 * gestionnaire avant `read()`, et remplace par un identifiant neuf celui qui ne passe pas.
	 */
	public static function validateSid(string $sid): bool {

		if(Session::model()->check('sid', $sid) === FALSE) {
			return FALSE;
		}

		if(self::getCache()->get(self::$cachePrefix.$sid) !== FALSE) {
			return TRUE;
		}

		return Session::model()
			->where('updatedAt >= NOW() - INTERVAL '.self::LIFETIME.' SECOND')
			->whereSid($sid)
			->exists();

	}

	/**
	 * Read session
	 */
	public static function read(string $sid): string {

		$result = self::getCache()->get(self::$cachePrefix.$sid);

		if($result === FALSE) {

			if(Session::model()->check('sid', $sid) !== FALSE) {

				$eSession = Session::model()
					->select([
						'content',
						'lastUpdate' => new \Sql('UNIX_TIMESTAMP() - UNIX_TIMESTAMP(updatedAt)', 'int'),
					])
					->where('updatedAt >= NOW() - INTERVAL '.self::LIFETIME.' SECOND')
					->whereSid($sid)
					->get();


			} else {
				throw new \Exception('Invalid sid "'.$sid.'"');
			}

			// No existing session
			// Create a new one
			if($eSession->empty()) {

				$sid = session_id();

				self::$content = '';

				if(!self::createSession($sid)) {

					self::$content = Session::model()
						->where('updatedAt >= NOW() - INTERVAL '.self::LIFETIME.' SECOND')
						->where('sid', $sid)
						->getValue('content') ?? '';

				}
			} else {

				self::$content = $eSession['content'];

				self::getCache()->set(self::$cachePrefix.$sid, self::$content, self::REGENERATION * 2);

				if($eSession['lastUpdate'] > self::REGENERATION) {

					Session::model()
						->whereSid($sid)
						->update('updatedAt = NOW()');

				}

			}

		} else {
			self::$content = $result;
		}

		return self::$content;

	}

	/**
	 * Write session
	 */
	public static function write(string $sid, string $content): bool {

		// Don't update session if regeneration date has not been reached and session has not changed
		if(self::$regenerate === FALSE and self::$content === $content) {
			return TRUE;
		}

		$properties = [
			'content' => $content,
			'updatedAt' => new \Sql('NOW()')
		];

		$length = strlen($properties['content']);

		if($length > self::MAX_LENGTH / (LIME_ENV !== ENV_DEV ? 1 : 2)) {
			throw new \Exception("Session length exhausted (".$length." bytes): ".var_export(array_keys($_SESSION), TRUE));
		}

		$affected = Session::model()
			->whereSid($sid)
			->update($properties);

		if($affected === 0) {
			self::getCache()->delete(self::$cachePrefix.$sid);
		} else {
			self::getCache()->set(self::$cachePrefix.$sid, $content, self::REGENERATION);
		}

		return TRUE;

	}

	/**
	 * Kill a session
	 */
	public static function kill(string $sid): bool {

		if($sid === NULL) {
			return FALSE;
		}

		Session::model()
			->whereSid($sid)
			->delete();

		self::getKillCache()->delete(self::$cachePrefix.$sid);

		return TRUE;
	}

	/**
	 * Le cache d'où une session tuée doit disparaître : celui que lisent les requêtes web, qui
	 * croient la clé avant la base (`read()`, `validateSid()`). Un processus qui n'a posé aucun cache,
	 * comme le cron qui ferme un compte, l'efface donc quand même de Redis, sans quoi la session
	 * resterait ouverte jusqu'à l'expiration de la clé.
	 */
	private static function getKillCache(): \Cache {

		$cache = self::getCache();

		if($cache instanceof \EmptyCache) {
			return \Cache::redis();
		}

		return $cache;

	}

	/**
	 * Kill all sessions for a given user, except the given one: the sessions that serve this user,
	 * and the sessions where this user serves another account (`userOld`). Closing the sessions of
	 * a borrowed account therefore also closes the session of the administrator who borrows it.
	 */
	public static function killByUser(\user\User $eUser, ?string $exceptSid = NULL): void {

		$cSession = Session::model()
			->select('sid')
			->union()
			->or(
				fn() => $this->whereUser($eUser),
				fn() => $this->whereUserOld($eUser)
			)
			->whereSid('!=', $exceptSid, if: $exceptSid !== NULL)
			->getCollection();

		foreach($cSession as $eSession) {
			self::kill($eSession['sid']);
		}

	}

	/**
	 * Kill all sessions for a given group of users: the sessions that serve one of them, and the
	 * sessions where one of them serves another account (`userOld`). Closing the sessions of a
	 * borrowed account therefore also closes the session of the administrator who borrows it.
	 */
	public static function killByUsers(array $users): void {

		$cSession = Session::model()
			->select('sid')
			->union()
			->or(
				fn() => $this->whereUser('IN', $users),
				fn() => $this->whereUserOld('IN', $users)
			)
			->getCollection();

		foreach($cSession as $eSession) {
			self::kill($eSession['sid']);
		}

	}

	/**
	 * Kill all active sessions
	 */
	public static function killAll(): void {

		Session::model()
			->all()
			->delete();

		self::getCache()->flush();

	}

	public static function getCache(): \Cache {

		if(self::$cache === NULL) {
			self::$cache = new \EmptyCache();
		}

		return self::$cache;

	}

	public static function setCache(\Cache $cache): void {
		self::$cache = $cache;
	}

	public static function setCachePrefix(string $prefix): void {
		self::$cachePrefix = $prefix;
	}

}

class SessionHandler implements \SessionHandlerInterface, \SessionIdInterface, \SessionUpdateTimestampHandlerInterface {

	public function open(string $path, string $name): bool {
		return TRUE;
	}

	public function close(): bool {
		return TRUE;
	}

	public function read(string $sid): string|false {
		return SessionLib::read($sid);
	}

	public function write(string $sid, string $content): bool {
		return SessionLib::write($sid, $content);
	}

	public function destroy(string $sid): bool {
		return SessionLib::destroy($sid);
	}

	public function gc(int $maxLifeTime): int|false {
		return FALSE;
	}

	public function create_sid(): string {
		return SessionLib::createSid();
	}

	public function validateId(string $sid): bool {
		return SessionLib::validateSid($sid);
	}

	public function updateTimestamp(string $sid, string $content): bool {
		return SessionLib::write($sid, $content);
	}

}

?>
