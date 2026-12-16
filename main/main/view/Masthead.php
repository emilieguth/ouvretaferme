<?php
/**
 * La tête d'un écran, partagée par le gabarit d'une structure, dont hérite celui d'un groupe
 * (`\main\DesignUi::getMasthead()`), et celui d'un réseau ou d'une AMAP (`GroupTemplate`), qui la
 * pose dans une bande (`\main\DesignUi::getPageMasthead()`). Leur premier parent commun,
 * `RootTemplate`, sert aussi les pages qui n'ont pas de tête : ce qu'une vue pose pour la tête se nomme
 * ici une fois, et une vue qui passe d'un gabarit à l'autre garde les noms qu'elle écrit.
 */
trait MastheadTemplate {

	/**
	 * Ce que la tête pose sous son titre : les onglets de l'écran en `.tab-item` rendus, leur repli, et
	 * les chiffres de l'écran. Des onglets de `Lime.Tab` nomment dans `mainTabsAttributes` le `.tabs`
	 * que le gabarit pose autour de la tête et du corps, où sont leurs panneaux. Le filtre de l'écran
	 * se pose à droite des onglets dans la tête d'un écran de structure, et en tête du corps d'un collectif
	 * (`hasMastheadFilter()`).
	 */
	public string $mainTabs = '';

	public array $mainTabsAttributes = [];

	public bool $mainTabsFold = FALSE;

	public string $mainFilter = '';

	public string $mainFigures = '';

	/** La tête d'un écran de structure ou de groupe, avec la classe et l'attribut `style` de son nœud. */
	protected function getMastheadElement(string $header, string $class, string $style): string {

		return \main\DesignUi::getMasthead(
			$header,
			$this->mainTabs,
			$this->hasMastheadFilter() ? $this->mainFilter : '',
			$this->mainFigures,
			$this->mainTabsFold,
			$class,
			$style,
			withGestures: $this->hasMastheadGestures()
		);

	}

	/** La bande d'un écran de réseau ou d'AMAP, qui porte sa tête, sa vignette ou la chaîne vide, et les classes qui posent sa teinte et la forme de son retour. */
	protected function getMastheadBand(string $header, string $icon, string $class): string {

		return \main\DesignUi::getPageMasthead(
			$header,
			$icon,
			tabs: $this->mainTabs,
			figures: $this->mainFigures,
			fold: $this->mainTabsFold,
			class: $class
		);

	}

	/**
	 * La tête porte-t-elle le filtre de l'écran, à droite de ses onglets ? Sur un collectif, les onglets
	 * mènent d'une page à l'autre et ne portent rien d'autre : le filtre, qui ne vaut que pour la page
	 * ouverte, passe en tête de son corps (`getMainFilter()`), décidé le 2026-11-23.
	 */
	protected function hasMastheadFilter(): bool {
		return TRUE;
	}

	/**
	 * Le filtre de l'écran en tête de son flux, sous la tête, ou la chaîne vide quand la tête le porte ou
	 * que l'écran n'en pose pas : un filtre vide ne laisse ni marge ni cadre.
	 */
	protected function getMainFilter(): string {

		if($this->mainFilter === '' or $this->hasMastheadFilter()) {
			return '';
		}

		return '<div class="util-page-filter">'.$this->mainFilter.'</div>';

	}

	/** La tête d'une structure ou d'un groupe sort-elle ses gestes, pour ranger les outils et la roue en barre ? */
	protected function hasMastheadGestures(): bool {
		return TRUE;
	}

	/**
	 * Les onglets de la tête et leurs panneaux, dans le corps, partagent un même `.tabs` : `Lime.Tab`
	 * remonte de l'onglet au `.tabs` le plus proche et n'y bascule que ses propres panneaux.
	 */
	protected function getMastheadScreen(string $screen): string {

		if($this->mainTabsAttributes === []) {
			return $screen;
		}

		return '<div class="tabs" '.attrs($this->mainTabsAttributes).'>'.$screen.'</div>';

	}

}
?>
