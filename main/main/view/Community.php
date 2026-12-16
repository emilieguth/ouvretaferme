<?php
/**
 * Un groupe vu de l'intérieur, sous le gabarit d'une ferme (décidé le 2026-10-31) : son nom en tête de la
 * colonne, ses rubriques dans la colonne, la tête de l'écran à sa couleur, puis l'écran. Un groupe n'a ni
 * univers, ni Bureau, ni « + » : la colonne ne porte qu'une liste, et le téléphone l'ouvre par un seul
 * jeton.
 *
 * Les vues partagées avec une ferme écrivent `nav` et `subNav` : le groupe ne les lit jamais, sa rubrique
 * ouverte est `tab`, ce qui laisse sans effet ici ce qu'une vue pose pour une ferme.
 */
class CommunityTemplate extends StructureTemplate implements CommunityCommonTemplate {

	use CommunityContentTemplate;

	public string $template = 'structure community ';

	/** La rubrique ouverte, une clé de `StructureCommunityUi::getNavItems()`. */
	public string $tab = '';

	/**
	 * Le jeton du téléphone et le voile de la feuille appellent `Structure`, qu'une ferme reçoit de
	 * `StructureUi` : un groupe passe par `StructureCommunityUi`, qui ne le charge pas.
	 */
	public function __construct() {

		parent::__construct();

		\Asset::js('structure', 'structure.js');

	}

	// Un réseau et un groupe de formation ont leur gabarit (`NetworkTemplate`) : rendus ici par erreur, ils
	// prendraient la colonne d'un groupe.
	protected function servesGroup(): bool {
		return (NetworkTemplate::serves($this->data->eStructure) === FALSE);
	}

	protected function getSections(): array {
		return [];
	}

	protected function hasHome(): bool {
		return FALSE;
	}

	protected function hasEntry(): bool {
		return FALSE;
	}

	/**
	 * Aucun jeton d'univers ni de navigation : la rubrique ouverte se marque dans la colonne, et le jeton
	 * `community`, déjà dans `$template`, porte tout ce que la feuille de style distingue d'une ferme.
	 */
	protected function buildSections(): void {
	}

	protected function buildAjaxHeader(AjaxTemplate $t): void {

		$t->package('main')->updateHeader(
			$this->tab,
			NULL,
			NULL,
			$this->getStructureSections(),
			$this->getStructureNav().$this->getNavFoot(),
			'',
			$this->getNavKey(),
		);

	}

	/**
	 * Ce que `updateHeader` compare pour garder la colonne : le groupe, et le sous-groupe regardé, parce que
	 * les adresses des rubriques le portent (`getNavItems()`). Changer de sous-groupe réécrit la colonne.
	 */
	protected function getNavKey(): string {

		$key = (string)$this->data->eStructure['id'];

		if($this->data->eSection->notEmpty()) {
			$key .= '-'.$this->data->eSection['id'];
		}

		return $key;

	}

	/**
	 * La liste des univers reste rendue, vide, pour la clé que `updateHeader` y lit : sans elle, chaque
	 * navigation réécrirait la colonne.
	 */
	protected function getStructureSections(): string {
		return '<div id="structure-nav-sections" class="structure-nav-sections-0" data-structure="'.$this->getNavKey().'"></div>';
	}

	/**
	 * Les rubriques du groupe, dans un seul groupe d'onglets, toujours visible faute d'univers à choisir :
	 * `updateHeader` y déplace la rubrique ouverte par `data-nav`.
	 */
	protected function getStructureNav(): string {

		$class = \structure\StructureUi::getClass($this->data->eStructure);

		$items = new $class()->getNavItems(
			$this->data->eStructure,
			$this->data->hasLearningShared,
			$this->data->eSection
		);

		$h = '<div onclick="Structure.closePanel();" class="structure-panel-scrim util-sheet-scrim"></div>';

		$h .= $this->getBodyColor(\structure\StructureUi::getCommunityColor($this->data->eStructure));

		$h .= '<nav id="structure-nav" class="structure-panel util-scroll-fade-column">';

			$h .= '<div data-section="community" class="structure-tabs">';
				$h .= \structure\StructureCommunityUi::getPanelTabs($items, $this->tab);
			$h .= '</div>';

			// La tablette range les rubriques sur une ligne, qui doit se replier quand elles n'y tiennent
			// pas : `Lime.TabFold` ne replie que des `.tab-item` posés à même leur `.tabs-item`, ce que la
			// colonne, qui enveloppe chaque rubrique, ne peut pas être.
			$h .= '<div class="structure-tabs-fold tabs tabs-h tabs-h-fold">';
				$h .= '<div class="tabs-item">';

					foreach($items as $key => ['href' => $href, 'label' => $label]) {
						$h .= '<a href="'.$href.'" data-nav="'.$key.'" class="tab-item'.($key === $this->tab ? ' selected' : '').'">'.$label.'</a>';
					}

				$h .= '</div>';
			$h .= '</div>';

		$h .= '</nav>';

		return $h;

	}

	/** Au téléphone, un seul jeton, qui ouvre la feuille des rubriques. */
	protected function getBar(): string {

		$h = '<div class="structure-bar">';
			$h .= '<a '.$this->getSectionGestures().' data-section="community" class="structure-nav-section structure-nav-section-community">';
				$h .= '<span class="structure-nav-section-icon">'.\Asset::icon('list').'</span>';
				$h .= '<span class="structure-nav-section-label">'.s("Menu").'</span>';
			$h .= '</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La tête de l'écran : celle qu'il pose, ou son titre seul. Les écrans qu'un groupe partage avec une
	 * ferme (notifications, clés API, paramétrage) n'écrivent que `title`, et la tête du groupe le porte.
	 */
	protected function getMainTitle(): string {

		if($this->mainTitle === NULL and $this->title !== NULL) {
			$this->mainTitle = \main\DesignUi::getPageHeader($this->title, level: $this->getTitleLevel());
		}

		return parent::getMainTitle();

	}

	// La tête d'un écran de groupe range ses outils et sa roue en barre, comme avant que le groupe passe sous le gabarit d'une ferme.
	protected function hasMastheadGestures(): bool {
		return TRUE;
	}

	// La tête d'un groupe garde ses onglets pour aller d'une page à l'autre : le filtre de l'écran ouvre son corps.
	protected function hasMastheadFilter(): bool {
		return FALSE;
	}

	// La tête prend la teinte du groupe, son onglet ouvert le contour de la tête (`util-masthead-bordered`),
	// et son retour la forme de celui d'un collectif, en surtitre (`util-masthead-back-plain`).
	protected function getMastheadClass(): string {
		return 'util-masthead-community util-masthead-bordered util-masthead-back-plain';
	}

	protected function getMastheadStyle(): string {
		return \structure\StructureUi::getCommunityColorStyle($this->data->eStructure);
	}

	protected function getContent(string $stream): string {
		return $this->getCommunityScope().$this->getCommunityContent($this->getMainFilter().$stream);
	}

}
?>
