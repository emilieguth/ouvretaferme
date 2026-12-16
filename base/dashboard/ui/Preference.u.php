<?php
namespace dashboard;

/**
 * Les contrôles de l'accueil en réglage : l'interrupteur que chaque titre prend à sa place, les
 * étages que l'on range, la barre qui ferme le réglage (L43, piste « Réglé sur place, depuis la
 * roue », tranchée le 2026-10-12).
 *
 * `DashboardUi` dessine l'accueil, ce fichier ce qui s'y pose quand on le règle : l'accueil ordinaire
 * n'en charge rien, ni Sortable ni `preference.js`.
 *
 * ⚠️ Comme tout le package, ce fichier **ne nomme aucun bloc ni aucune contribution**, et ne cite aucun
 * `\<package>\DashboardUi` littéral : les noms voyagent en variable et la classe du package se résout à
 * l'exécution. `test/DashboardBlockSentinel.t.php` lit tous les fichiers d'ici sauf `test/`.
 */
class PreferenceUi {

	public function __construct() {
		\Asset::lib('util', 'Sortable-1.11.0.js');
		\Asset::js('dashboard', 'preference.js');
	}

	/**
	 * Les actions du réglage, et le choix d'une vue sur l'accueil. Elles portent la structure en
	 * `post-id`, que `ModulePage::write()` relit et valide (`framework/core/Module.php`) : c'est le droit
	 * de la structure qui garde le geste, et non la confiance qu'on met dans l'écran qui l'envoie.
	 */
	const string ACTION_HIDDEN = '/dashboard/preference:doUpdateHidden';
	const string ACTION_POSITIONS = '/dashboard/preference:doUpdatePositions';
	const string ACTION_TITLE = '/dashboard/preference:doUpdateTitle';
	const string ACTION_VIEW = '/dashboard/preference:doUpdateView';

	/**
	 * L'identifiant de la carte d'un raccourci, que `doUpdateHidden` renvoie.
	 */
	public static function getShortcutId(string $name): string {
		return 'dashboard-setting-shortcut-'.$name;
	}

	/**
	 * La rangée des raccourcis (L113), que l'on range sous le `post-scope` de leur emplacement.
	 *
	 * `onrender` et non `DOMContentLoaded`, qui ne se redéclenche pas après une navigation ajax.
	 */
	public function getShortcutSort(\structure\Structure $eStructure): string {
		return ' onrender="DashboardPreference.initRow(this)" post-scope="'.DashboardSetting::SHORTCUT.'"'.$this->getSortAction($eStructure);
	}

	/**
	 * Une colonne de blocs, que nomme `data-column`, la colonne que poste un bloc qu'on y dépose. Elle ne
	 * porte pas d'univers : chaque cellule porte le sien en `data-section`, et c'est l'univers du bloc
	 * pris qui borne le geste et ce qu'il poste.
	 *
	 * Rend les attributs de la grille de la colonne, que getTiles() pose. Ceux du rangement arrivent déjà écrits par
	 * getSortAction(), sous une clé numérique, qu'attrs() pose telle quelle.
	 */
	public function getColumnSort(\structure\Structure $eStructure, string $column): array {
		return [
			'onrender' => 'DashboardPreference.initColumn(this)',
			'data-column' => $column,
			ltrim($this->getSortAction($eStructure))
		];
	}

	/**
	 * Le titre d'une colonne en réglage, écrit à sa place (`util-inplace-field`) : le membre la renomme
	 * là où il lit son nom, et l'efface pour lui rendre celui de l'accueil, que la réponse réécrit dans
	 * le champ. Le champ porte le nom en vigueur, et non le nom de l'accueil en attente, que le
	 * composant pâlit comme un champ à remplir. Le formulaire part quand le champ change, ou par
	 * Entrée, et la réponse ne rend que ce titre.
	 */
	public function getColumnTitle(\structure\Structure $eStructure, string $column, array $titles): string {

		$form = new \util\FormUi();
		$name = new DashboardUi()->getColumnName($column);

		$h = $form->openAjax(self::ACTION_TITLE, ['id' => self::getColumnTitleId($column)]);
			$h .= $form->hidden('id', $eStructure);
			$h .= $form->hidden('column', $column);
			$h .= $form->text('title', $titles[$column] ?? $name, [
				'class' => 'util-inplace-field util-inplace-field-fit',
				'placeholder' => $name,
				'maxlength' => PreferenceColumn::model()->getPropertyRange('title')[1],
				'onchange' => 'this.form.requestSubmit()'
			]);
		$h .= $form->close();

		return $h;

	}

	public static function getColumnTitleId(string $column): string {
		return 'dashboard-column-title-'.$column;
	}

	private function getSortAction(\structure\Structure $eStructure): string {
		return ' data-sort-url="'.self::ACTION_POSITIONS.'" post-id="'.$eStructure['id'].'"';
	}

	/**
	 * L'interrupteur d'un bloc, ou d'un raccourci sous le nom de son emplacement en guise d'univers :
	 * `doUpdateHidden` cherche alors le nom parmi les raccourcis que le membre peut choisir.
	 *
	 * Il poste ce que le geste écrit, et non l'état présent : l'interrupteur allumé poste « cache »,
	 * et c'est ce qui rend l'action idempotente quand deux clics se suivent.
	 *
	 * ⚠️ Les clés postées restent en **minuscules** : l'analyseur HTML abaisse les noms d'attributs, et
	 * un `post-figureName` ne posterait rien.
	 */
	public function getBlockSwitch(\structure\Structure $eStructure, string $scope, string $name, bool $on): string {

		return \util\TextUi::switch([
			'data-ajax' => self::ACTION_HIDDEN,
			'post-id' => $eStructure['id'],
			'post-name' => $name,
			'post-scope' => $scope,
			'post-hidden' => $on ? 1 : 0
		], on: $on, textOn: s("Oui"), textOff: s("Non"));

	}

	/**
	 * La barre qui ferme le réglage, posée en bas de l'écran pendant qu'on règle : la barre d'un mode
	 * du système de design, et non un bandeau de message, le réglage étant un état de l'écran et non
	 * une nouvelle (retours du 01/11/2026). « Terminer » est un lien vers l'accueil : chaque geste est
	 * déjà écrit, il n'y a rien à valider.
	 */
	public function getBar(\structure\Structure $eStructure): string {
		return \util\BatchUi::mode(s("Réglage du tableau de bord"), '<a href="'.DashboardUi::url($eStructure).'" class="btn btn-primary">'.s("Terminer").'</a>');
	}

}
?>
