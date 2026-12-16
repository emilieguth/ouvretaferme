<?php
/**
 * Une AMAP vue de l'intérieur, sous le bandeau d'un groupe : le bureau qui la gère, l'adhérent qui
 * y a son espace, le référent qui y suit ses producteurs entrent tous par lui. Les onglets sont les
 * menus que `MenuLib::getAmapGroupMenus()` ouvre au compte connecté, posés par `AmapAction`. Les pages
 * d'un menu qui en a plusieurs se rendent en onglets de tête de chacune d'elles.
 *
 * Les vues y écrivent `nav` et `subNav`, les noms de `StructureTemplate`, pour qu'un écran que l'AMAP
 * partage avec une ferme garde une seule écriture.
 */
class AmapTemplate extends GroupTemplate implements DynamicTemplate {

	use \Notifiable;

	public string $template = 'amap base structure-phone';

	/** Le menu ouvert. */
	public ?string $nav = NULL;

	/** La page ouverte dans ce menu. */
	public ?string $subNav = NULL;

	/** L'écran est l'un des onglets de l'espace de l'adhérent, qu'un autre gabarit peut titrer autrement. */
	public bool $spaceTab = FALSE;

	/**
	 * La bande du tableau de bord, rendue en tête du contenu, et la phrase de ses distributions, qu'un
	 * autre gabarit peut poser dans sa propre tête à la place de la bande.
	 */
	public string $mainHero = '';

	public string $mainHeroContext = '';

	private ?array $tabs = NULL;

	/**
	 * Le gabarit d'une page de l'AMAP, que l'hôte qui la sert peut remplacer par le sien. Ses observateurs
	 * appartiennent au code de la commercialisation, que l'export public retire.
	 */
	public static function create(): AmapTemplate {

		if(\structure\StructureSetting::hasCommercialisationApp()) {
			return self::notify('main\\getAmapTemplate')[0] ?? new AmapTemplate();
		} else {
			return new AmapTemplate();
		}

	}

	protected function getTabs(): array {

		return $this->tabs ??= new \structure\StructureAmapUi()->getGroupTabs($this->data->eStructure, $this->data->amapMenus);

	}

	/** Les menus du bureau dans la barre du bas (`StructureAmapUi::getBarTabs()`). */
	protected function getBarTabs(): array {

		return new \structure\StructureAmapUi()->getBarTabs($this->getTabs(), $this->nav ?? '', $this->subNav ?? '');

	}

	// Une vue qui pose ses propres onglets de tête les garde : `getGroupPageTabs()` ne rend rien sur un
	// écran qui n'est pas une page d'un menu `tabbed`.
	protected function getMain(string $stream): string {

		$tabs = new \structure\StructureAmapUi()->getGroupPageTabs($this->getTabs(), $this->nav ?? '', $this->subNav ?? '');

		if($tabs !== '') {
			$this->mainTabs = $tabs;
		}

		return parent::getMain($stream);

	}

	protected function getContent(string $stream): string {
		return $this->mainHero.$stream;
	}

	protected function getBandStyle(): string {

		return \structure\StructureUi::getCommunityColorStyle($this->data->eStructure);

	}

	// La pastille de l'onglet ouvert prend la teinte de la bande claire qui suit.
	protected function getBandClass(): string {
		return 'community-header-amap';
	}

	// Un adhérent hors du bureau n'a pas de rangée (`getGroupTabs()`).
	protected function getBandTabs(): string {

		$tabs = $this->getTabs();

		if($tabs === []) {
			return '';
		}

		return \structure\StructureCommunityUi::getTabsRow($tabs, $this->nav ?? '', $this->subNav ?? '');

	}

	// On n'entre dans une AMAP et on n'en sort que par le bureau : la personne n'a aucun geste à porter dans la bande.
	protected function getBandActions(): string {
		return '';
	}

	protected function getMastheadIcon(): string {
		return \structure\StructureAmapUi::getGroupTabIcon($this->nav);
	}

	// La teinte de l'AMAP, et le retour d'un collectif, en surtitre.
	protected function getMastheadClass(): string {
		return 'util-masthead-amap util-masthead-back-plain';
	}

	// La bande claire prend la couleur du bandeau, celle de l'univers AMAP.
	protected function getMastheadStyle(): string {
		return $this->getBandStyle();
	}

	// Les pages d'un menu s'ouvrent depuis son onglet ou depuis la tête de l'écran : la barre sous le
	// bandeau n'a rien à porter.
	protected function getBandScope(): string {
		return '';
	}

}
?>
