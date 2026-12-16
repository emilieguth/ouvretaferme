<?php
/**
 * Le gabarit d'un collectif vu de l'intérieur : un bandeau à sa couleur, son nom en titre, sa rangée
 * d'onglets en bas du bandeau, la bande claire qui porte le titre de l'écran, puis l'écran. Un réseau
 * (`NetworkTemplate`) et une AMAP (`AmapTemplate`) le partagent, chacun avec ses onglets, ses
 * commandes, sa teinte et ce qu'il pose sous la rangée : la forme du bandeau et de la bande ne se
 * recopie pas d'un gabarit à l'autre, sinon les deux divergent au premier réglage.
 */
abstract class GroupTemplate extends BaseTemplate {

	use MastheadTemplate;
	use StructureNavTemplate;

	/** La largeur du téléphone, celle de `Structure.BAR` (`structure.js`) et de `template-structure.css`. */
	private const PHONE = 'not all and (min-width: 768px) and (min-height: 600px)';

	public ?string $mainTitle = NULL;

	private ?array $barTokens = NULL;

	public function __construct() {

		parent::__construct();

		\Asset::css('main', 'template-community.css');

		if($this->hasPhoneFrame()) {
			\Asset::css('main', 'template-structure.css');
			\Asset::js('structure', 'structure.js');
		}

		self::buildAssets();

	}

	/**
	 * Le téléphone prend-il la barre du haut, la barre du bas et les feuilles d'une ferme ? Le mot
	 * `structure-phone` le dit dans `$template`, comme `presentation` (`BaseTemplate::buildPresentation()`) :
	 * un hôte qui sert l'AMAP sous sa propre barre (`LocalAmapTemplate`) ne le pose pas.
	 */
	protected function hasPhoneFrame(): bool {
		return in_array('structure-phone', explode(' ', $this->template), TRUE);
	}

	/** Un collectif n'a ni champ de saisie ni tableau de bord : pas de « + » dans sa barre. */
	protected function hasEntry(): bool {
		return FALSE;
	}

	protected function hasDashboardNav(): bool {
		return FALSE;
	}

	// La bande d'un réseau ou d'une AMAP ne porte pas de filtre (`DesignUi::getPageMasthead()`) : il ouvre le corps.
	protected function hasMastheadFilter(): bool {
		return FALSE;
	}

	// Un collectif ouvre des pages à qui n'en est pas membre, comme le site d'une AMAP : la barre ne lui
	// donne alors que le nom.
	protected function isNavMember(): bool {
		return $this->data->eStructure->isMember();
	}

	/**
	 * Les rubriques de la barre du bas, sur le tableau que lit `StructureCommunityUi::getBarTabs()`, ou un
	 * tableau vide pour ne pas rendre la barre.
	 */
	abstract protected function getBarTabs(): array;

	/**
	 * Au téléphone, la barre du haut d'une ferme et sa barre du bas, sous la barre du site, que la largeur
	 * masque. Le bureau garde la barre du site et le bandeau, et masque celles-ci (`template-structure.css`).
	 */
	protected function getNav(): string {

		$h = parent::getNav();

		if($this->hasPhoneFrame()) {

			$h .= $this->getNavTop();
			$h .= $this->getBar();

			if($this->hasSelector()) {
				$h .= $this->getSelector();
			}

		}

		return $h;

	}

	/** La barre du bas, sur les rubriques du collectif (`getBarTabs()`). */
	protected function getBar(): string {
		return \structure\StructureCommunityUi::getBar($this->getBarTokens());
	}

	/**
	 * Le panneau des feuilles de la barre du bas, dans `<header>` comme celui d'une ferme
	 * (`StructureCommunityUi::getBarSheets()`), dès que la barre a un jeton. La couleur du collectif y monte sur `<body>`, au téléphone
	 * seulement, le bureau gardant celle de son bandeau, et elle vient du type de la structure (`getCommunityColor()`).
	 */
	protected function getHeader(): string {

		if($this->hasPhoneFrame() === FALSE) {
			return '';
		}

		$tokens = $this->getBarTokens();

		$h = $this->getBodyColor(\structure\StructureUi::getCommunityColor($this->data->eStructure), self::PHONE);

		if($tokens === []) {
			return $h;
		}

		$h .= '<div onclick="Structure.closePanel();" class="structure-panel-scrim util-sheet-scrim"></div>';
		$h .= \structure\StructureCommunityUi::getBarSheets($tokens);

		return $h;

	}

	private function getBarTokens(): array {

		return $this->barTokens ??= $this->getBarTabs();

	}

	// Le `<body>` n'est pas remplacé en navigation ajax : une feuille laissée ouverte survivrait à la
	// navigation et s'afficherait par-dessus l'écran d'arrivée.
	protected function buildAjax(string $stream): AjaxTemplate {

		$t = parent::buildAjax($stream);
		$t->qs('body')->removeAttribute('data-panel');
		$t->qs('body')->removeAttribute('data-section');

		return $t;

	}

	/** L'attribut `style` du bandeau, qui pose sa couleur, ou la chaîne vide. */
	abstract protected function getBandStyle(): string;

	/**
	 * Le surtitre du bandeau, ou la chaîne vide pour ne pas rendre sa ligne. La valeur est posée telle
	 * quelle dans le balisage : un libellé de `s()`, jamais une saisie.
	 */
	protected function getBandType(): string {
		return '';
	}

	/** La rangée d'onglets du bandeau, que la barre du bas remplace sous 768 px. */
	abstract protected function getBandTabs(): string;

	/** Le menu de la personne, au bout de la rangée. */
	abstract protected function getBandActions(): string;

	/** Ce que la barre claire sous le bandeau porte, ou la chaîne vide pour ne pas la rendre. */
	abstract protected function getBandScope(): string;

	// Un bandeau que le collectif ne peut plus remplacer ne se rend plus, même encore posé en base.
	// Un groupe de formation n'en a jamais (`acceptBanner()`).
	protected function hasBanner(): bool {

		return (
			$this->data->eStructure->acceptBanner() and
			$this->data->eStructure['banner'] !== NULL
		);

	}

	// Sans photo, rien : pas de bloc vide portant un dégradé, qui assombrirait l'aplat sans rien
	// recouvrir.
	protected function getBandMedia(): string {

		if($this->hasBanner() === FALSE) {
			return '';
		}

		return '<div class="community-header-media" style="background-image: url('.new \media\StructureBannerUi()->getUrlByElement($this->data->eStructure, 'l').')"></div>';

	}

	/** Le contenu de l'écran, sous la bande claire. */
	protected function getContent(string $stream): string {
		return $stream;
	}

	/** La vignette de la bande claire, l'icône de l'onglet ouvert, ou la chaîne vide. */
	abstract protected function getMastheadIcon(): string;

	/** Les classes de la bande claire, qui posent sa teinte et la forme de son retour, ou la chaîne vide. */
	abstract protected function getMastheadClass(): string;

	/**
	 * L'attribut `style` qui donne à la bande claire et au corps de l'écran la couleur du collectif,
	 * même sous une photo, où le bandeau n'en porte plus l'encre (`getBandStyle()`) : la vignette en tire son
	 * encre, sur le blanc de la vignette et non sur la photo, et une bande util-start du corps son bord.
	 */
	abstract protected function getMastheadStyle(): string;

	/** La classe du bandeau, ou la chaîne vide. */
	protected function getBandClass(): string {
		return '';
	}

	protected function getMain(string $stream): string {

		return $this->getBand().$this->getMastheadScreen($this->getMasthead().$this->getBody($this->getMainFilter().$stream));

	}

	// La bande sort du .container, qui borne la largeur du contenu : l'aplat va d'un bord à l'autre,
	// ce qu'il contient reste aligné sur le reste de la page.
	protected function getBand(): string {

		$class = $this->getBandClass();

		$h = '<div class="community-header'.($class === '' ? '' : ' '.$class).'"'.$this->getBandStyle().'>';

			$h .= $this->getBandMedia();

			$h .= '<div class="container community-header-layout">';

				$h .= '<div class="community-header-inner">';

					// Sans surtitre, la ligne ne se rend pas : vide, elle laisserait sa hauteur plancher
					// au-dessus du nom.
					$type = $this->getBandType();

					if($type !== '') {

						$h .= '<div class="community-main-back">';
							$h .= '<span class="util-scope-line-title util-scope-line-title-sm">'.$type.'</span>';
						$h .= '</div>';

					}

					// Les commandes changent de ligne avec la largeur sans changer de place ici : la grille
					// du bandeau (`community-header-layout`, template-community.css) les pose au bout des
					// onglets à 992 px et au-dessus. En dessous, elles vont sur la ligne du surtitre, ou au bout de
					// celle du nom quand le bandeau n'en a pas, et toujours sous 768 px, où le surtitre ne se montre pas.
					// ⚠️ La participation de la personne et l'administration vivent dans les rubriques
					// « Profil » et « Administrer » : un bouton à part ici ressemblait à un onglet sans en être un.
					$h .= '<div class="community-main-actions">';

						$h .= $this->getBell();
						$h .= $this->getBandActions();

					$h .= '</div>';

				$h .= '</div>';
				// Au bureau, le nom ouvre la liste des structures du compte, comme celui de la barre du haut au
				// téléphone, que le bandeau remplace à cette largeur : le menu du compte ne la porte pas.
				if($this->hasPhoneFrame() and $this->isNavMember() and $this->hasSelector()) {

					// La dernière lettre et le chevron sont insécables ensemble : une coupure reste permise devant une
					// icône, même derrière un gluon, et le chevron tomberait seul sous un nom long. Une lettre et non
					// le dernier mot, que le titre doit pouvoir couper (`overflow-wrap: anywhere`) sans déborder.
					preg_match('/^(.*)(\X)$/su', $this->data->eStructure['name'], $parts);

					$h .= '<h1><a class="community-header-switch" '.$this->getSelectorTrigger().'>'.encode($parts[1]).'<span class="community-header-switch-end">'.encode($parts[2]).$this->getSelectorIcon().'</span></a></h1>';

				} else {
					$h .= '<h1>'.encode($this->data->eStructure['name']).'</h1>';
				}

				// La rangée est le bas de la bande : son soulignement actif touche la limite de
				// l'aplat et sépare la navigation du contenu, au lieu de flotter au-dessus.
				// La pastille claire de l'onglet ouvert annonce la bande claire qui suit (N1, 22/10).
				// Un adhérent hors du bureau n'a pas d'onglet : la rangée ne se rend pas, faute de quoi
				// sa marge et son rembourrage laisseraient une bande vide sous le nom.
				$tabs = $this->getBandTabs();

				if($tabs !== '') {
					$h .= '<div class="community-header-tabs community-tabs-pill">'.$tabs.'</div>';
				}

			$h .= '</div>';

			// ⚠️ La barre claire **prolonge le bandeau** : elle est sœur du container et porte le
			// sien, jamais imbriquée dedans — `.container` se dimensionne sur l'écran, et deux
			// imbriqués débordent sans rien dire. Le média du bandeau est en `inset: 0`, donc la
			// photo la traverse déjà sans qu'il y ait rien à faire.
			$scope = $this->getBandScope();

			// La bande ne se rend pas vide : son fond et son filet laisseraient une lisière blanche
			// de vingt pixels sous les onglets, mesurée, là où il n'y a rien à dire.
			if($scope !== '') {

				$h .= '<div class="community-header-scope">';
					$h .= '<div class="container">'.$scope.'</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/** La cloche du bandeau, la même que celle de la barre du haut (`getNavBell()`). */
	protected function getBell(): string {
		return $this->getNavBell();
	}

	/**
	 * La bande claire en tête de l'écran, qui porte son titre, ou la chaîne vide pour un écran sans
	 * titre : le tableau de bord d'une AMAP pose sa propre bande dans le corps.
	 */
	protected function getMasthead(): string {

		$header = $this->getTitle();

		if($header === '') {
			return '';
		}

		$h = '<div class="community-masthead"'.$this->getMastheadStyle().'>';

			$h .= $this->getMastheadBand($header, $this->getMastheadIcon(), $this->getMastheadClass());

		$h .= '</div>';

		return $h;

	}

	// Un écran qui pose ses propres `.container` (`mainContainer`, le tableau de bord de l'AMAP) ne
	// s'enferme pas dans celui du gabarit : `.container` se dimensionne sur l'écran, et deux
	// imbriqués débordent.
	protected function getBody(string $stream): string {

		$h = '<div class="community-wrapper"'.$this->getMastheadStyle().'>';

			$h .= '<div class="community-main">';

				$h .= '<div class="community-main-content">';
					$h .= $this->getContent($stream);
				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		return ($this->mainContainer === FALSE) ? $h : '<div class="container">'.$h.'</div>';

	}

	/** La tête de l'écran est le titre de la page : le bandeau porte le nom du collectif en surtitre. */
	public function getTitleLevel(): int {
		return 1;
	}

	/** La tête de l'écran, que la bande claire porte, ou la chaîne vide pour ne pas rendre la bande. */
	public function getTitle(): string {

		return $this->mainTitle ?? (($this->title === NULL) ? '' : $this->getTitleDefault());

	}

	/** La tête d'un écran qui n'a pas posé de `mainTitle`. */
	protected function getTitleDefault(): string {
		return \main\DesignUi::getPageHeader($this->title, level: $this->getTitleLevel());
	}

}
?>
