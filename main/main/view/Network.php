<?php
/**
 * Un réseau vu de l'intérieur, sous le bandeau d'un collectif (`GroupTemplate`) et non sous le gabarit
 * d'une ferme comme un groupe (`CommunityTemplate`) : décidé le 2026-10-31, le réseau garde son affichage,
 * comme une AMAP, et un groupe de formation le prend aussi depuis le 2026-11-10. `CommunityAction` choisit
 * l'un ou l'autre gabarit par `serves()`, et les vues qu'ils se partagent sont typées par ce qu'ils ont en
 * commun (`CommunityCommonTemplate`).
 */
class NetworkTemplate extends GroupTemplate implements DynamicTemplate, CommunityCommonTemplate {

	use CommunityContentTemplate;

	public string $template = 'community base structure-phone';

	/** La rubrique ouverte, une clé de `StructureCommunityUi::getNavItems()`. */
	public string $tab = '';

	/**
	 * Le collectif se rend-il sous ce gabarit plutôt que sous la colonne d'un groupe ? La réponse vit ici
	 * seule : le routage (`CommunityAction`) et les deux gardes la lisent, et elles ne peuvent pas
	 * diverger.
	 */
	public static function serves(\structure\Structure $eStructure): bool {
		return ($eStructure->isNetwork() or $eStructure->isEducation());
	}

	// Seul un collectif de `serves()` passe ici : un autre groupe sous ce gabarit perdrait sa colonne, et
	// une AMAP ou une ferme ses menus.
	public function build(Closure $callback): mixed {

		if(self::serves($this->data->eStructure) === FALSE) {
			throw new NotExpectedAction('Unexpected group');
		}

		return parent::build($callback);

	}

	// Sous une photo, l'encre dérivée de la couleur se lirait sur le dégradé sombre de l'image, qui la
	// cache : le bandeau garde alors les jetons par défaut, donc du blanc.
	protected function getBandStyle(): string {

		return $this->hasBanner() ? '' : \structure\StructureUi::getCommunityColorStyle($this->data->eStructure);

	}

	protected function getBandClass(): string {
		return 'community-header-network';
	}

	// ⚠️ La rangée reste pendant la mise en route : le parcours ne tient que l'accueil, et les autres
	// écrans s'ouvrent depuis lui.
	// Les rubriques sont celles de la colonne d'un groupe. La maison y est une icône, que la barre du bas nomme
	// (`getBarTabs()`).
	protected function getBandTabs(): string {

		$class = \structure\StructureUi::getClass($this->data->eStructure);

		$tabs = [];

		foreach(new $class()->getNavItems($this->data->eStructure, $this->data->hasLearningShared, $this->data->eSection) as $key => ['href' => $href, 'label' => $label]) {
			$tabs[$key] = ['href' => $href, 'label' => $label, 'end' => FALSE];
		}

		$tabs['home']['label'] = \Asset::icon('house-fill');

		return \structure\StructureCommunityUi::getTabsRow($tabs, $this->tab);

	}

	// La maison du bandeau prend son nom dans la barre du bas, où chaque jeton porte son icône.
	protected function getBarTabs(): array {

		$class = \structure\StructureUi::getClass($this->data->eStructure);

		$tabs = new $class()->getNavItems($this->data->eStructure, $this->data->hasLearningShared, $this->data->eSection);
		$tabs['home']['label'] = s("Accueil");

		return \structure\StructureCommunityUi::getBarTabs($tabs, $this->tab);

	}

	// La personne n'a plus de menu dans la bande : son rôle, ses fermes et son départ sont dans la
	// rubrique « Profil », ouverte à tout membre.
	protected function getBandActions(): string {
		return '';
	}

	protected function getBandScope(): string {
		return $this->getCommunityScope();
	}

	protected function getMastheadIcon(): string {
		return \structure\StructureUi::getCommunityTabIcon($this->tab);
	}

	// La bande a sa propre teinte, la même pour tous les collectifs servis ici (`--network-background`), et
	// le retour d'un collectif, en surtitre.
	protected function getMastheadClass(): string {
		return 'util-masthead-network util-masthead-back-plain';
	}

	protected function getMastheadStyle(): string {
		return \structure\StructureUi::getCommunityColorStyle($this->data->eStructure);
	}

	protected function getContent(string $stream): string {
		return $this->getCommunityContent($stream);
	}

}
?>
