<?php
namespace learning;

class LearningSetting extends \Settings {

	/**
	 * La durée d'une invitation au réseau envoyée à un encadrant depuis une formation : celle d'une
	 * invitation de l'administrateur, que son écran règle, n'a pas de valeur par défaut.
	 */
	const SUPERVISOR_INVITE_DAYS = 30;

	/**
	 * Les formations ouvertes à tous, formations de l'équipe, catalogue public et administration
	 * compris. Ouvert en dev, fermé en production. Une propriété et non une constante : un test pose
	 * `FALSE` pour jouer la production en dev, où tout est ouvert, et remet la valeur en fin de méthode.
	 */
	public static bool $active = (LIME_ENV === ENV_DEV);

	/**
	 * Les structures dont les formations s'ouvrent quand `$active` est faux, lues par
	 * `Structure::acceptLearning()`. Tout ce qui passe par elles s'ouvre avec : leurs formations,
	 * leurs dates, leurs pages publiques, et ce que leurs fermes membres en lisent.
	 * En dev, le réseau des tests (`LearningNetworkFixtureTest::COMMUNITY_NETWORK`), que le test de la
	 * production simulée oppose au groupe de formation absent de la liste, et le réseau des tutoriels
	 * du décor (`LearningTutorialFixtureTest::COMMUNITY_TUTORIAL`), qui tient le rôle de `$structureTutorial`.
	 * En production, `STRUCTURE_BETA_PROD`, qui porte le réseau des tutoriels (`STRUCTURE_TUTORIAL`)
	 * et trois réseaux demandés le 2026-09-29, le 2026-11-13 et le 2026-12-09.
	 *
	 * Retirer une structure de la liste lui coupe l'accès sans rien effacer : ses formations, ses
	 * dates et ses inscriptions restent en base, ses pages répondent comme une adresse inconnue, ses
	 * inscrits ne lisent plus ses formations, et les crons cessent de leur écrire. La remettre rend
	 * tout tel quel.
	 *
	 * Sur le bac à sable, ni cette liste ni les deux réseaux ci-dessous ne nomment une structure : ces identifiants
	 * sont ceux de la production, et ceux du bac à sable sont les siens (décidé le 2026-11-17).
	 */
	const STRUCTURE_BETA = (LIME_ENV === ENV_DEV) ? [\structure\FixtureLib::G3, \structure\FixtureLib::G7] : ((LIME_ENV === ENV_SANDBOX) ? [] : self::STRUCTURE_BETA_PROD);

	#[\ClosedSource]
	const STRUCTURE_BETA_PROD = [];

	/**
	 * Le réseau qui publie les tutoriels de Ouvretaferme, que tout visiteur lit sans compte
	 * (`Course::acceptTutorial()`), et que l'équipe écrit par l'API. Créé en production le 2026-10-16
	 * par le script de `migration/2026-10-15-e-learning-tutoriels-t0.md`, et posé aussi dans la liste de production de
	 * `STRUCTURE_BETA`. Le même identifiant vaut en dev, sans branche : la base de dev est une copie
	 * de la production, qui retrouve ce réseau à chaque rechargement, alors qu'un réseau créé en dev
	 * perd son numéro au rechargement suivant au profit d'une structure de production.
	 * `STRUCTURE_BETA` suffit à lui ouvrir l'écriture des formations par l'API
	 * (`Structure::acceptApiScope()`) : le poser aussi dans `StructureSetting::API_STRUCTURE_BETA`
	 * lui ouvrirait l'écriture de tous les autres domaines. NULL dit qu'aucun réseau ne publie de
	 * tutoriels : `acceptTutorial()` ne reconnaît alors aucune formation.
	 * Une propriété et non une constante, comme `$active` : un test y pose un réseau du décor le
	 * temps d'une méthode.
	 */
	public static ?int $structureTutorial = (LIME_ENV === ENV_SANDBOX) ? NULL : self::STRUCTURE_TUTORIAL;

	#[\ClosedSource]
	const ?int STRUCTURE_TUTORIAL = NULL;

	/**
	 * La formation en ligne du réseau des tutoriels que `/aide/formations-comptabilite` montre comme
	 * `/aide` montre l'aide : tenir sa comptabilité dans Ouvretaferme. Un tutoriel parmi les autres pour
	 * tout le reste, fiche et sommaire des tutoriels compris. Le même identifiant vaut en dev, copie de
	 * la production, comme `$structureTutorial`. NULL : aucune formation, la page n'existe pas.
	 * Une propriété et non une constante : un test y pose une formation du décor le temps d'une méthode.
	 */
	public static ?int $courseAccounting = (LIME_ENV === ENV_SANDBOX) ? NULL : self::COURSE_ACCOUNTING;

	#[\ClosedSource]
	const ?int COURSE_ACCOUNTING = NULL;

	/**
	 * La formation en ligne du réseau des tutoriels que `/articles` montre : l'aide à la comptabilité
	 * agricole, qui reprend les articles d'aide écrits auparavant dans le code. Un tutoriel parmi les
	 * autres pour tout le reste, comme `$courseAccounting`.
	 * La formation porte le même identifiant en dev et en production. Tant qu'elle n'est pas publiée,
	 * `/articles` et chaque article n'existent pas.
	 * Sans branche d'environnement : la formation se lit bornée au réseau des tutoriels, nul sur le bac
	 * à sable. NULL : aucune formation, `/articles` n'existe pas.
	 * Une propriété et non une constante : un test y pose une formation du décor le temps d'une méthode.
	 */
	public static ?int $courseArticles = self::COURSE_ARTICLES;

	#[\ClosedSource]
	const ?int COURSE_ARTICLES = NULL;

	/**
	 * L'adresse des articles, où se lit la formation de `$courseArticles`.
	 */
	const string URL_ARTICLES = '/articles/';

	/**
	 * Les rubriques des anciennes adresses (`/articles/index?category=…`, et le début de
	 * `/articles/{category}/{fqn}`), dans l'ordre où la formation les reprend en phases : une rubrique
	 * mène à la phase de même rang.
	 */
	const ARTICLE_CATEGORIES = ['how-to', 'vat', 'asset', 'closing'];

	/**
	 * Les articles de `/articles/{category}/{fqn}` repris par la formation de `$courseArticles` : pour
	 * chaque ancienne adresse (31, l'article sur le carburant ayant deux rubriques), le module qui porte
	 * l'article, puis chaque ancre de ses anciennes sections avec la leçon qui l'a reprise. Les anciens liens, ancre comprise, mènent ainsi à la même partie.
	 * Les identifiants sont ceux de la production, relevés après le report des articles le 2026-11-29 :
	 * en dev, la formation de même numéro porte d'autres modules, et chaque article y est introuvable.
	 * Chaque lecture vérifie que le module est de la formation publiée et que la leçon est de son module :
	 * une ligne qui ne désigne pas la formation rend l'adresse introuvable.
	 * Une propriété et non une constante : un test y pose les modules de son décor le temps d'une méthode.
	 */
	public static array $articles = self::ARTICLES;

	#[\ClosedSource]
	const ARTICLES = [];

	/**
	 * Le réseau dont les formations peuvent avoir un prix pour une structure qui tient un abonnement
	 * Gestion ou Pilotage (`Course::priceSubscribed`) : l'abonnement est celui de Ouvretaferme, seul
	 * son réseau en décide (demande du 2026-11-14). Un réseau nommé, jamais tous : un autre réseau ne
	 * voit pas le champ (`Course::acceptPriceSubscribed()`). En dev, un réseau de recette
	 * (`STRUCTURE_SUBSCRIPTION_DEV`), celui de production (`STRUCTURE_SUBSCRIPTION_PROD`) n'y
	 * existant pas. NULL : aucun réseau. Ce réseau seul peut aussi soumettre l'inscription à ses
	 * formations à un abonnement (`Course::acceptSubscriptionCheck()`).
	 * Une propriété et non une constante, comme `$structureTutorial` : un test y pose un réseau du
	 * décor le temps d'une méthode.
	 */
	public static ?int $structureSubscription = (LIME_ENV === ENV_DEV) ? self::STRUCTURE_SUBSCRIPTION_DEV : ((LIME_ENV === ENV_SANDBOX) ? NULL : self::STRUCTURE_SUBSCRIPTION_PROD);

	#[\ClosedSource]
	const ?int STRUCTURE_SUBSCRIPTION_DEV = NULL;

	#[\ClosedSource]
	const ?int STRUCTURE_SUBSCRIPTION_PROD = NULL;

	/**
	 * Le réseau dont une date en visio crée sa réunion Zoom depuis l'écran, sur le compte Zoom de
	 * l'exploitant (`Date::acceptCreateZoomMeeting()`). NULL : aucun réseau, jamais tous. Une
	 * propriété et non une constante, comme `$structureSubscription` : un test y pose un réseau du
	 * décor le temps d'une méthode.
	 *
	 * Le même réseau en dev qu'en production (décidé le 2026-11-30) : les identifiants du compte Zoom
	 * ne sont posés que dans le secret de la production (`ZoomSetting::isConfigured()`), et sans eux
	 * `ZoomLib` répond `NOT_CONFIGURED` avant tout appel. En dev, le geste reste visible et échoue
	 * sans rien envoyer.
	 */
	public static ?int $structureZoom = self::STRUCTURE_ZOOM;

	#[\ClosedSource]
	const ?int STRUCTURE_ZOOM = NULL;

	/**
	 * La recherche de `/tutoriels`, appelée à chaque frappe : le texte tapé est lu sur 100 caractères
	 * au plus, le texte des leçons n'est cherché qu'à partir de 3, en deçà duquel presque toutes en
	 * parlent, et 20 leçons au plus sortent par leur texte, la liste invitant à préciser au-delà.
	 */
	const TUTORIAL_SEARCH_LENGTH = 100;
	const TUTORIAL_SEARCH_TEXT_FROM = 3;
	const TUTORIAL_SEARCH_TEXT_MAX = 20;

	/**
	 * Les pages de l'aide et des articles qui répondent à des titres de sujets de la communauté
	 * (`LessonLib::getRelated()`) se cherchent par mots : de 3 lettres au moins, pour garder « TVA »,
	 * hors des mots qui tournent une question sans en dire le sujet, et 6 au plus, les plus fréquents,
	 * chacun coûtant une requête sur le texte des leçons. Le `s` ou le `x` d'un pluriel ne se retire que
	 * d'un mot de plus de 5 lettres, pour garder « prix » ou « mois ».
	 */
	const RELATED_TERM_FROM = 3;
	const RELATED_TERMS_MAX = 6;
	const RELATED_PLURAL_FROM = 6;
	const RELATED_STOPWORDS = [
		'les', 'des', 'une', 'sur', 'par', 'pas', 'est', 'mon', 'mes', 'son', 'ses', 'qui', 'que', 'aux', 'ton', 'tes',
		'leur', 'via', 'oui', 'non', 'ont', 'sont', 'fin', 'ans', 'moi', 'toi', 'lui', 'ils', 'eux', 'car',
		'passe', 'passer', 'mettre', 'met', 'mets', 'alors', 'aussi', 'autre', 'autres', 'avant', 'avec', 'avez', 'avoir', 'bien', 'bonjour', 'ceci', 'cela',
		'cette', 'ces', 'chez', 'comme', 'comment', 'dans', 'depuis', 'deux', 'dois', 'doit', 'donc', 'elle', 'elles',
		'encore', 'entre', 'est-ce', 'etre', 'fait', 'faire', 'faut', 'leurs', 'mais', 'merci', 'meme', 'mien',
		'nous', 'notre', 'nos', 'peut', 'peux', 'plus', 'pour', 'pourquoi', 'quand', 'quel', 'quelle', 'quelles',
		'quels', 'quoi', 'sans', 'sous', 'suis', 'tout', 'toute', 'tous', 'tres', 'vers', 'votre', 'vous', 'apres', 'contre',
	];

	/**
	 * Une heure, en secondes, pendant laquelle la recherche d'un mot dans le texte des leçons sert sans se refaire
	 * (`LessonLib::getRelated()`) : une page de l'aide corrigée paraît dans la communauté au plus tard une heure après.
	 */
	const RELATED_CACHE = 3600;

	/**
	 * Le nombre d'avis affichés à partir duquel la note moyenne paraît, sur la carte comme sur la
	 * fiche (lot L15c, Q15 sous mandat) : un ou deux avis ne font pas une moyenne.
	 */
	const REVIEWS_THRESHOLD = 3;

	/**
	 * Le bloc du Bureau qui met en avant les formations à la comptabilité ne propose une date qu'à
	 * partir du surlendemain : une inscription du jour ou de la veille arriverait trop tard pour que le
	 * réseau la confirme.
	 */
	const HIGHLIGHT_FROM = '+2 days';

	/**
	 * Trois dates au plus par formation dans ce bloc : une carte reste à la hauteur de ses voisines,
	 * et la fiche donne les suivantes.
	 */
	const HIGHLIGHT_DATES = 3;

	/**
	 * Depuis quand une demande d'attestation MSA retient la suivante : retient un double clic ou un
	 * second envoi trop proche à la même personne, sans empêcher une relance le lendemain.
	 */
	const VIVEA_ATTESTATION_FROM = '-1 hour';

	/**
	 * Le jour où l'envoi des documents de fin de formation est parti (lot G194), à relire à sa mise en
	 * production. « À faire » ne rappelle le certificat VIVEA que des dates finies depuis ce jour : l'envoi pose
	 * `DateEnrollment::closingMailedAt`, vide sur toutes les dates d'avant, que le réseau a clôturées
	 * sans lui. La constante et sa condition (`NetworkHomeLib::isCertificateAwaited()`) se retirent
	 * `DateLib::CLOSING_TODO_DAYS` jours après ce jour, quand la borne suffit seule.
	 */
	const CLOSING_TODO_FROM = '2026-12-11';

	/**
	 * Une inscription partie payer depuis la page publique (`DateEnrollment::PAYING`) reprend son
	 * lien de paiement pendant `PAYING_LINK_DAYS`, et s'efface avec sa vente après
	 * `PAYING_KEEP_DAYS` (`DateEnrollmentLib::purgePaying()`). L'écart couvre la session de paiement
	 * de 24 heures ouverte juste avant que le lien ne se reprenne plus : aucune ne survit à la purge.
	 */
	const PAYING_LINK_DAYS = 1;
	const PAYING_KEEP_DAYS = 2;

	/**
	 * Le rappel d'avant la date part au passage quotidien de `learning/cron/dateEnrollment`, à
	 * `REMIND_TIME`, pour une date qui commence de `REMIND_FROM_DAYS` à `REMIND_TO_DAYS` jours plus
	 * tard (inclus), sur une ligne confirmée depuis plus de `REMIND_CONFIRMED_DAYS` jour
	 * (`DateEnrollmentLib::getRemindable()`). L'intervalle du cron reste écrit en clair, que la porte
	 * du push lit : `DateEnrollmentRemindAheadTest` le lie à `REMIND_TIME`.
	 */
	const REMIND_FROM_DAYS = 1;
	const REMIND_TO_DAYS = 2;
	const REMIND_CONFIRMED_DAYS = 1;
	const REMIND_TIME = '07:30:00';

	/**
	 * Ce qui tourne sans structure sous la main (crons, observateur de connexion, « Mes
	 * formations », menus) tourne dès qu'une structure au moins est ouverte : chacun borne ensuite
	 * ce qu'il lit aux formations ouvertes.
	 */
	public static function isActiveAnywhere(): bool {

		return (
			self::$active or
			self::STRUCTURE_BETA !== []
		);

	}

}
?>
