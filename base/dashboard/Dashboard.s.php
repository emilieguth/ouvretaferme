<?php
namespace dashboard;

/**
 * L'accueil d'un membre dans une structure : un tableau fait de blocs qu'apportent les packages, et un
 * poste du haut fait de contributions qu'ils apportent de la même façon.
 *
 * Le moteur ne nomme aucun bloc. Un package en apporte par deux classes au nom fixe,
 * `\<package>\DashboardLib` et `\<package>\DashboardUi`, que la convention résout depuis le segment
 * précédant le premier tiret du nom du bloc, comme `Fail::format()` résout les `AlertUi`. Il n'y a
 * donc ni registre, ni table, ni liste à tenir à jour. Le contrat est écrit dans
 * `base/dashboard/CLAUDE.md` et tenu par `test/DashboardBlockSentinel.t.php`.
 */
class DashboardSetting extends \Settings {

	/**
	 * Les sections sous lesquelles l'écran range les blocs, dans l'ordre où elles s'y suivent.
	 *
	 * C'est tout ce que le moteur sait du rangement : un bloc désigne sa section, le moteur en tient
	 * l'ordre et le libellé (`DashboardUi::getSectionName()`). L'ordre est celui des onglets du produit
	 * (`main/main/view/Structure.php:72-92`, « Production · AMAP · Vente · Gestion ·
	 * Paramètres ») : c'est l'ordre fixe du rail, de la barre du téléphone et de l'accueil, où le membre
	 * ne range plus ses univers (retours du 01/11/2026).
	 *
	 * La liste est comparée aux cas de `structure\Structure::canSection()` par la sentinelle : c'est
	 * cette méthode qui fait foi, une section qu'elle ne connaît pas n'étant ouvrable par personne.
	 */
	const array SECTIONS = ['production', 'amap', 'commercialisation', 'accounting', 'settings'];

	/**
	 * Les trois colonnes de l'accueil, dans l'ordre où l'écran les lit : ce qui demande un geste, ce qui
	 * se surveille, puis le bilan de la semaine passée (direction « Agir à gauche, suivre à droite »,
	 * retenue le 2026-10-14, L45 ; bilan sorti de « À suivre » à sa demande le 2026-10-19,
	 * L69).
	 *
	 * Un bloc désigne sa colonne comme il désigne sa section, et le moteur n'en tient que l'ordre et le
	 * titre (`DashboardUi::getColumnName()`) : une table qui rangerait les blocs ici serait le `match`
	 * par bloc que le cadre a retiré. La section, elle, reste dans la déclaration. Elle ne range plus
	 * l'accueil, elle teinte la cellule et ordonne les blocs à l'intérieur de chaque colonne.
	 *
	 * Les emplacements ne déclarent pas de colonne, le socle les pose par leur mot : la file ouvre
	 * « À faire », ou celle où le membre l'a posée (`DashboardLib::getQueue()`).
	 *
	 * Un bloc déclare l'une des trois, « Bilan » comprise depuis L114 (demandé le 2026-10-28), où les
	 * bilans de l'année sont des blocs comme les autres depuis L161.
	 */
	const string TODO = 'todo';
	const string FOLLOW = 'follow';
	const string REVIEW = 'review';

	const array COLUMNS = [self::TODO, self::FOLLOW, self::REVIEW];

	/**
	 * Les formes d'un bloc dans sa colonne (L46). `TILE` est une tuile de la grille, `WIDE` une tuile sur
	 * le rang entier, pour un bloc dont la liste a besoin de la largeur, et `NOTE` la
	 * feuille épinglée du planning sur le rang entier, pour un bloc qui porte ce que le membre s'est écrit.
	 * `OPEN` sort le bloc des colonnes : titré comme une colonne, posé sur le fond de la page sous les
	 * trois, sur toute la largeur, pour un bloc qui propose plutôt qu'il ne compte (L55, « sors à essayer
	 * de son bloc rose » ; sous les colonnes depuis L69).
	 *
	 * Dans une bande d'univers (le tableau de bord d'une AMAP, `DashboardUi::getSection()`), `WIDE` pose
	 * la cellule avant la grille de son univers, sous son titre, quel que soit son rang de déclaration ;
	 * les autres formes y sont des cellules de la grille.
	 *
	 * Le bloc déclare sa forme comme sa colonne, et le socle la rend sans savoir quel bloc la porte : le
	 * package ne dessine ni tuile ni feuille, sans quoi il ne pourrait plus être déplacé.
	 */
	const string TILE = 'tile';
	const string WIDE = 'wide';
	const string NOTE = 'note';
	const string OPEN = 'open';

	const array SHAPES = [self::TILE, self::WIDE, self::NOTE, self::OPEN];

	/**
	 * Les emplacements du poste du haut, dans l'ordre où l'écran les lit.
	 *
	 * Un bloc est une carte rangée sous la bande de son univers ; le poste, lui, est une composition
	 * unique qui mêle les univers, et le contrat de bloc ne sait pas l'exprimer. Un package y apporte
	 * donc une **contribution** plutôt qu'un bloc, et désigne l'emplacement qu'elle occupe. Le moteur
	 * nomme les emplacements, jamais leurs occupants, exactement comme il nomme les sections et jamais
	 * les blocs qu'elles rangent.
	 *
	 * - `QUEUE` · une ligne de ce qui attend un geste, rangée par ce qu'elle attend
	 *   (`DashboardLib::compareQueue()`) et non par univers. La file ouvre la colonne de gauche (L45), ou
	 *   celle où le membre l'a posée, et s'éteint entière (L161b, `DashboardLib::getQueue()`).
	 *
	 * Le bilan de l'année, qui occupait un emplacement de la colonne « Bilan », est un bloc de chaque
	 * package depuis L161 (décidé le 2026-11-06) : tout ce que les colonnes montrent s'éteint et se
	 * déplace.
	 *
	 * - `SHORTCUT` · les raccourcis du membre, une rangée de jetons sous le champ de saisie, ou à sa place
	 *   quand le rôle n'en a pas (L113, piste P3 décidée le 2026-10-27). Chacun mène à un écran que le rôle
	 *   ouvre, sans rien compter. Le membre les choisit et les range dans le réglage, une ligne de
	 *   préférence par raccourci, et un occupant peut se démultiplier en un raccourci par élément
	 *   (`each`, `DashboardLib::loadShortcuts()`).
	 *
	 * - `WEATHER` · la météo du moment et des trois jours qui viennent, dans le groupe Bureau du menu,
	 *   sous ses entrées (L52, demandé le 2026-10-17). Elle ne se règle pas (`SLOTS_FIXED`).
	 *
	 * - `NEWS` · les dernières nouvelles du blog de Ouvretaferme (L40). Elles parlent du produit et non
	 *   de la structure : elles ne vivent dans aucun univers, et l'accueil ne les range dans aucune
	 *   colonne. Elles ont leur page (L50), que l'entrée « Les nouveautés » du groupe Bureau ouvre, et
	 *   l'entrée paraît dès qu'il y en a une (L46, `DashboardLib::loadNews()`). Elles ne se règlent pas (`SLOTS_FIXED`).
	 *
	 * Un emplacement de plus est un mot ajouté ici et une méthode de rendu dans le socle. Une affiche
	 * (un nombre, une phrase, un lien) a été prévue puis retirée le 2026-09-29 : son nombre
	 * paraissait déjà dans la file et dans le bloc des commandes du jour. Le chiffre de la semaine en une
	 * phrase sous la date (L62) a été retiré le 2026-10-29.
	 */
	const string QUEUE = 'queue';
	const string WEATHER = 'weather';
	const string NEWS = 'news';
	const string SHORTCUT = 'shortcut';

	const array SLOTS = [self::WEATHER, self::SHORTCUT, self::QUEUE, self::NEWS];

	/**
	 * Les emplacements que le membre ne règle pas : ni interrupteur dans le panneau, ni ligne de
	 * préférence lue. Leur occupant paraît dès que la structure et le rôle l'offrent et qu'il a quelque
	 * chose à dire, et le refus d'un réglage sur son nom passe par la vérification du nom de
	 * `Preference` (arbitré le 2026-10-05).
	 */
	const array SLOTS_FIXED = [self::WEATHER, self::NEWS];

	/**
	 * La valeur de `home` d'un raccourci qui, sur la carte de la structure de l'accueil du compte, se range dans la
	 * grille de démarrage tant qu'elle paraît, et sinon parmi les autres raccourcis, jamais seul (décidé le 2026-12-13) :
	 * une pastille seule sur la carte d'une structure neuve se lirait comme une publicité. Sa case porte le titre de la
	 * pièce (`getTitle()`), un but comme ses voisines, et sa pastille le libellé de `render()`.
	 */
	const string HOME_START = 'start';

	/**
	 * Ce que coûte un bloc, et donc quand il est rendu.
	 *
	 * `LIGHT` ne lit que la base commune. `HEAVY` ouvre une base de structure, que `/` ne branche pas, ou
	 * paie une lecture qu'on ne veut pas sur `/` : il n'est jamais une contribution. Tous deux se rendent
	 * dans la page de l'accueil, et seul `HEAVY` admet `deferred`.
	 *
	 * Un bloc qui déclare en plus `deferred` paie une lecture qu'on ne veut pas dans le temps de la page :
	 * le socle rend un emplacement, que la route du bloc remplit par ajax une fois l'écran affiché. Il en
	 * coûte une requête de plus et un bloc qui arrive après l'écran, d'où un `deferred` réservé à ce dont
	 * chaque mesure à froid dépasse 100 ms sur la plus grosse structure de dev (décidé le 2026-11-17).
	 * Aucun bloc ne le déclare depuis que les meilleures ventes sont rendues dans la page (décidé le 2026-11-18).
	 */
	const string LIGHT = 'light';
	const string HEAVY = 'heavy';

	/**
	 * Le `focus` d'un bloc qui se déroule sur place : le lien « N autres … » le rappelle avec cette
	 * valeur, et son `load()` rend alors la liste entière au lieu de s'arrêter à son plafond (L115). Le
	 * socle la transporte comme les autres valeurs de `focus`, sans l'interpréter ; elle est nommée ici
	 * parce que plusieurs packages la lisent, et qu'une date ne la prendra jamais pour elle.
	 */
	const string ALL = 'all';

	/**
	 * Le drapeau qui ouvre l'écran d'accueil à une structure, lu par la route de l'écran, par la route
	 * d'un bloc, par celle du panneau de personnalisation et par le réglage qu'il écrit, chacun pour la
	 * structure qu'il touche.
	 *
	 * Il en fait aussi le point d'arrivée du membre : `structure\Structure::getAccessSection()`,
	 * `getMenuSection()` et l'onglet Bureau du gabarit de structure (`StructureTemplate::hasHome()`) le
	 * lisent. Un second drapeau les réglait à part, et une structure qui allumait la bêta voyait l'écran
	 * sans rien pour y mener ; il est retiré (retours du 01/11/2026).
	 *
	 * ⚠️ Une closure et non une constante : une constante se définit une fois par processus, et seule une
	 * closure laisse un test éprouver une structure fermée.
	 */
	public static \Closure $enabled;

	/**
	 * La barrière tient ici et non dans la closure : les tests remplacent `$enabled` pour ouvrir les
	 * structures de leur décor, et une barrière posée dans la closure tomberait avec chacun d'eux.
	 *
	 * - Une AMAP n'a jamais l'accueil, quels que soient les drapeaux. Son tableau de bord est
	 *   `/ferme/<id>/tableau-de-bord` (`amap/dashboard`), qui reprend ses blocs par `loadSection()`.
	 *   La navigation, elle, ne passe pas par ici : elle est la même pour toutes les structures.
	 * - Un producteur n'y entre qu'avec l'offre Pilotage (`Structure::hasPilotage()`).
	 */
	public static function isEnabled(\structure\Structure $eStructure): bool {

		return (
			$eStructure->isAmap() === FALSE and
			$eStructure->hasPilotage() and
			(self::$enabled)($eStructure)
		);

	}

	/**
	 * Le drapeau qui pose l'équipe en 3D dans la tête de l'accueil (A8 de 3d-avatars), lu par la route de l'écran.
	 *
	 * L'équipe ne vit que sur l'accueil : elle ne s'ouvre jamais plus largement que `$enabled`, et `isTeam()` le tient.
	 * Sa valeur est `FEATURE_DASHBOARD_TEAM`, TRUE par défaut (plus bas), qui peut se refermer sans fermer l'accueil.
	 *
	 * L'équipe n'est montrée qu'à un membre : `canRead()` ouvre aussi l'accueil d'une école et d'une structure partagée
	 * en communauté, dont le visiteur n'a pas à voir les membres.
	 *
	 * ⚠️ Une closure et non une constante, pour la raison écrite sur `$enabled`.
	 */
	public static \Closure $team;

	public static function isTeam(\structure\Structure $eStructure): bool {
		return (
			self::isEnabled($eStructure) and
			$eStructure->isMember() and
			(self::$team)($eStructure)
		);
	}

	/**
	 * Le plus grand nombre de membres dont l'accueil envoie le personnage. La tête n'en montre que ce que sa largeur
	 * tient, six à 1854 px (planche v3 d'A8) : au-delà, une fiche de personnage ne servirait qu'à alourdir la page.
	 */
	const int TEAM_MAX = 12;

	/**
	 * Le plus grand nombre d'absences que la liste de la tête nomme : quatre lignes tiennent dans la hauteur du rang
	 * (planche v6, arbitrage 26). Au-delà, une dernière ligne compte les autres et mène à l'onglet Absences du planning.
	 */
	const int TEAM_ABSENCES_MAX = 4;

	/**
	 * Le plus grand nombre de modèles téléversés que la tête monte. Un modèle pèse jusqu'à 1 Mo et se lit avant que
	 * la scène s'ouvre : au-delà, les membres suivants montent leur composition, qui ne coûte aucune lecture.
	 */
	const int TEAM_UPLOADS_MAX = 6;

	/**
	 * La part d'un jour d'absence dans la liste de la tête (`DashboardLib::getAbsences()`) : toute la journée, le matin
	 * seul, l'après-midi seul, ou quelques heures. La liste dit le jour seul pour une journée entière, suivi de ses
	 * plages pour quelques heures, et seule une journée entière met la personne au second plan.
	 */
	const string ABSENCE_DAY = 'day';
	const string ABSENCE_MORNING = 'morning';
	const string ABSENCE_AFTERNOON = 'afternoon';
	const string ABSENCE_HOURS = 'hours';

	/**
	 * La règle d'un drapeau, séparée de sa valeur : `TRUE` ouvre toutes les structures, une liste
	 * n'ouvre que les siennes, le nom d'une fonctionnalité ouvre d'un coup toutes celles qui l'ont
	 * (`Structure::conf()`). Un test l'éprouve sur la valeur de son choix.
	 */
	public static function accepts(\structure\Structure $eStructure, bool|array|string $flag): bool {

		if(is_string($flag)) {
			return (bool)$eStructure->conf(\structure\Feature::class)[$flag];
		}

		return ($flag === TRUE or (is_array($flag) and in_array($eStructure['id'], $flag, TRUE)));

	}

	/**
	 * Le package qui apporte un bloc ou une contribution, dérivé du segment qui précède le premier
	 * tiret de son nom.
	 *
	 * C'est l'unique dérivation du cadre, et elle sert des deux côtés : le `DashboardLib` du package
	 * pour ce qu'il sait du bloc, son `DashboardUi` pour ce qu'il en montre. Les deux formes de
	 * déclaration se résolvent par la même convention, et le nom s'écrit de la même façon.
	 */
	public static function getPackage(string $block): string {
		return explode('-', $block)[0];
	}

	/**
	 * Le `DashboardLib` qui apporte un bloc ou une contribution : sa déclaration, sa donnée, et où mène
	 * son geste de pied.
	 *
	 * ⚠️ Une closure et non un appel direct, pour la même raison que `$enabled` : elle laisse un test
	 * éprouver le moteur sans fabriquer en base la donnée dont le bloc a besoin.
	 */
	public static \Closure $resolve;

	public static function resolve(string $block): string {
		return (self::$resolve)($block);
	}

}

// Le fichier de secrets est chargé par `main/Lime.s.php` avant les réglages des packages : une
// valeur qu'il pose est déjà là, et seul un poste qui n'en pose aucune reçoit ce défaut.
// L'équipe vaut TRUE par défaut : `isTeam()` la borne par `isEnabled()`, donc là où l'écran est ouvert. Le `secret.c.php` d'un poste peut poser `FEATURE_DASHBOARD_TEAM` pour la refermer sans
// fermer l'accueil.
if(defined('FEATURE_DASHBOARD_TEAM') === FALSE) {
	define('FEATURE_DASHBOARD_TEAM', TRUE);
}

// Ouvert à toutes les structures (décidé le 2026-11-12), l'accueil n'est plus borné que par `isEnabled()`.
DashboardSetting::$enabled = fn(\structure\Structure $eStructure): bool => TRUE;

DashboardSetting::$team = fn(\structure\Structure $eStructure): bool => DashboardSetting::accepts($eStructure, FEATURE_DASHBOARD_TEAM);

DashboardSetting::$resolve = fn(string $block): string => '\\'.DashboardSetting::getPackage($block).'\\DashboardLib';
?>
