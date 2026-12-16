<?php
namespace amap;

/**
 * Les pastilles d'aide des écrans d'une AMAP : chaque écran, et chaque geste qui écrit sans retour,
 * mène à sa leçon de l'aide, et à sa partie quand la leçon en a une. Seule cette classe nomme les
 * leçons de l'AMAP : un écran pose `getButton()` avec sa clé, et la page dit si l'aide paraît
 * (`StartLib::hasHelp()`).
 *
 * Une leçon se lit par sa clé dans `\learning\HelpUi::LESSONS`. Tant que sa clé n'y est pas, sa
 * pastille ne rend rien, sans place vide ni lien vers l'accueil de l'aide : elle s'allume le jour où la
 * clé y entre, sans autre code.
 */
class HelpUi {

	/**
	 * L'écran ou le geste, puis la clé de sa leçon et l'ancre de sa partie, `NULL` pour la tête de la
	 * leçon. Les ancres sont celles que l'auteur a enregistrées sur chaque partie, que rien ne recalcule.
	 */
	const SCREENS = [
		'close' => ['amap-demarrer', 'fermer-l-amap'],
		'contract' => ['amap-contrats', NULL],
		'contract-publish' => ['amap-contrats', 'publier-le-contrat'],
		'contract-tunnel' => ['amap-contrats', NULL],
		'customers' => ['amap-adherents', NULL],
		'dashboard' => ['amap-demarrer', NULL],
		'distribution-cancel' => ['amap-distributions', 'annuler-une-distribution'],
		'distribution-postpone' => ['amap-distributions', 'reporter-une-livraison'],
		'distributions' => ['amap-distributions', NULL],
		'duties' => ['amap-permanences', NULL],
		'enroll' => ['amap-souscriptions', 'souscrire-a-un-contrat'],
		'holder-cancel' => ['amap-producteur', 'les-distributions'],
		'holder-postpone' => ['amap-producteur', 'les-distributions'],
		'producer-contracts' => ['amap-contrats', NULL],
		'producer-delivery' => ['amap-producteur', 'vos-regles-de-retrait'],
		'producer-distributions' => ['amap-producteur', 'les-distributions'],
		'producer-payments' => ['amap-reglements', NULL],
		'producers' => ['amap-producteurs', NULL],
		'producers-contracts' => ['amap-contrats', NULL],
		'producers-wallets' => ['amap-reglements', 'les-cagnottes-vues-du-bureau'],
		'referent-space' => ['amap-producteurs', 'les-referents'],
		'referents' => ['amap-producteurs', 'les-referents'],
		'requests' => ['amap-formulaire', 'recevoir-les-demandes'],
		'settings' => ['amap-demarrer', 'choisir-les-fonctionnalites-de-l-amap'],
		'settings-charter' => ['amap-demarrer', 'la-charte'],
		'settings-remind' => ['amap-demarrer', 'les-rappels-aux-adherents'],
		'sheet' => ['amap-distributions', 'la-feuille-de-distribution'],
		'sheet-producer' => ['amap-producteur', 'les-distributions'],
	];

	/**
	 * Les leçons en ligne dont la clé n'est pas encore dans `LESSONS` : leurs pastilles restent
	 * éteintes. Une clé en sort le jour où elle y entre.
	 */
	const AWAITED = [];

	/**
	 * Le lien de la pastille d'un écran, ou `NULL` quand sa leçon n'est pas dans `$lessons`. Les leçons
	 * se passent en argument pour qu'un test éprouve l'allumage d'une leçon sans toucher à la constante.
	 */
	public static function getUrl(string $screen, array $lessons = \learning\HelpUi::LESSONS): ?string {

		[$lesson, $anchor] = self::SCREENS[$screen];

		if(array_key_exists($lesson, $lessons) === FALSE) {
			return NULL;
		}

		return \learning\HelpUi::url($lesson).($anchor === NULL ? '' : '#section-'.$anchor);

	}

	/**
	 * La pastille d'un écran, ou rien quand l'aide ne paraît pas sur l'AMAP ou que sa leçon manque.
	 * Dans un panneau, `$blank` l'ouvre dans un autre onglet, pour ne pas fermer un formulaire rempli.
	 */
	public static function getButton(string $screen, bool $help, string $size = '', bool $blank = FALSE): string {

		if($help === FALSE) {
			return '';
		}

		$url = self::getUrl($screen);

		if($url === NULL) {
			return '';
		}

		return \learning\HelpUi::getButton($url, blank: $blank, size: $size);

	}

	/**
	 * Un titre suivi de la pastille de son geste, en petit, ou le titre seul : un panneau ou une section
	 * de l'écran qui la pose ne garde ni espace ni place vide quand elle ne paraît pas. Elle s'ouvre dans
	 * un autre onglet, pour ne pas fermer un formulaire rempli.
	 */
	public static function getTitle(string $title, string $screen, bool $help): string {

		$button = self::getButton($screen, $help, 'btn-xs', blank: TRUE);

		return ($button === '') ? $title : $title.' '.$button;

	}

}
?>
