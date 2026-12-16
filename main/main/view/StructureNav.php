<?php
/**
 * La barre du haut d'une structure au téléphone, partagée par le gabarit d'une ferme, dont hérite celui
 * d'un groupe, et par celui d'un réseau ou d'une AMAP (`GroupTemplate`), qui la rend sous son propre
 * `<nav>` : le nom de la structure et la liste des structures du compte, la cloche, le « + » de saisie et
 * le compte. Leur premier parent commun, `RootTemplate`, sert aussi les pages qui n'en ont pas : la barre
 * s'écrit ici une fois, et les deux familles de gabarits ne divergent pas au premier réglage.
 */
trait StructureNavTemplate {

	/** Le « + » de saisie paraît-il, au bout de la barre et de la barre du bas ? */
	abstract protected function hasEntry(): bool;

	/** Le « + » se pose-t-il dans la tête de la colonne, à droite de la cloche ? */
	abstract protected function hasDashboardNav(): bool;

	/**
	 * La barre montre-t-elle ce que seul un membre lit : l'étoile et le logo, qui disent l'adhésion de la
	 * structure à l'association, et la liste des structures du compte, que `selector.p.php` refuse sur une
	 * structure dont il n'est pas membre ? Sans elle, la barre ne porte que le nom.
	 */
	abstract protected function isNavMember(): bool;

	/**
	 * La barre du haut : le nom, qui ouvre la liste des structures du compte, les marques d'un groupement
	 * et d'une ferme de formation, puis les gestes de la barre (`getNavActions()`).
	 */
	protected function getNavTop(): string {

		$h = '<div class="structure-nav-wrapper">';

			$h .= '<div class="structure-nav-title">';

				if(OTF_DEMO) {
					$h .= '<a href="'.\planning\TabUi::url($this->data->eStructure).'">'.encode($this->data->eStructure['name']).'</a>';
				} else {

					$canUpdate = (
						$this->data->eStructure->canManage() or
						$this->data->eStructure->canPersonalData()
					);

					// Le nom ouvre la liste des structures du compte, recherche comprise.
					$member = $this->isNavMember();
					$switch = ($member and $this->hasSelector());

					if($switch) {
						$h .= '<a class="structure-nav-identity structure-nav-switch" '.$this->getSelectorTrigger().'>';
					} else {
						$h .= '<div class="structure-nav-identity">';
					}

						// Un logo réel ou rien : un carré vide décalerait le nom de l'axe de la colonne.
						$hasLogo = (
							$member and
							$this->data->eStructure['logo'] !== NULL
						);

						if($hasLogo) {
							$h .= '<div class="structure-nav-logo">';
								$h .= \structure\StructureUi::getRealLogo($this->data->eStructure, '2rem');
							$h .= '</div>';
						}

						if($canUpdate) {

							$h .= '<div>';
								$h .= '<span class="structure-nav-name">'.encode($this->data->eStructure['name']).'</span>';
								if($switch) {
									$h .= $this->getSelectorIcon();
								}
							$h .= '</div>';

						} else {
							$h .= '<span>';
								$h .= '<span class="structure-nav-name">'.encode($this->data->eStructure['name']).'</span>';
								if($switch) {
									$h .= $this->getSelectorIcon();
								}
							$h .= '</span>';
						}

					if($switch) {
						$h .= '</a>';
					} else {
						$h .= '</div>';
					}

				}

			$h .= '</div>';

			// Hors du nom : dans la colonne, la marque prend une rangée à elle sous le nom et la cloche,
			// seule largeur où elle tienne sans couper le nom (`template-structure.css`).
			if(OTF_DEMO === FALSE and $canUpdate) {

				if($this->data->eStructure->isShop()) {
					$h .= '<div class="structure-nav-title-type"><span class="badge badge-outline">'.s("Groupement de producteurs").'</span></div>';
				}

				if($this->data->eStructure->producerType() === \structure\Structure::TRAINING) {
					$producerType = \structure\StructureUi::p('producerType');
					$h .= '<div class="structure-nav-title-type"><span class="badge badge-outline">'.$producerType->displayIcons[\structure\Structure::TRAINING].'  '.$producerType->displayValues[\structure\Structure::TRAINING].'</span></div>';
				}

			}

			$h .= '<div class="structure-nav-actions">';
				$h .= $this->getNavActions();
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les gestes de la barre du haut : la cloche, le « + » de saisie quand le tableau de bord est ouvert
	 * (`hasDashboardNav()`), et le compte. La colonne n'y garde que la cloche et le « + », la tablette et le
	 * téléphone que la cloche et le compte. Paramètres n'y est pas : la tablette le range au bout des univers
	 * (`StructureTemplate::getStructureSections()`), la colonne à son pied et le téléphone dans sa barre du bas.
	 *
	 * Le compte se rend aussi au pied de la colonne (`StructureTemplate::getNavFoot()`), et la cloche d'un réseau
	 * ou d'une AMAP dans son bandeau, chaque exemplaire masqué à la largeur où l'autre paraît : le pied vit dans
	 * `<header>`, le bandeau dans `<main>` et la barre du haut dans `<nav>`, des zones de la grille qu'un même
	 * nœud ne traverserait qu'en position fixe. La cloche ne porte donc qu'un attribut par structure, que les
	 * vues des notifications adressent à tous ses exemplaires (`NotificationUi::getBellSelector()`).
	 */
	protected function getNavActions(): string {

		$h = $this->getNavBell();

		if($this->hasDashboardNav()) {
			$h .= $this->getNavEntry();
		}

		$h .= $this->getNavAccount('bottom');

		return $h;

	}

	/** La cloche, ou la chaîne vide quand les notifications de la structure ne sont pas ouvertes au compte. */
	protected function getNavBell(): string {

		if(
			$this->data->isLogged and
			\notification\NotificationSetting::isEnabled($this->data->eStructure) and
			array_key_exists($this->data->eStructure['id'], $this->data->notificationsUnseen)
		) {
			return new \notification\NotificationUi()->getBell($this->data->eStructure, $this->data->notificationsUnseen[$this->data->eStructure['id']]);
		} else {
			return '';
		}

	}

	/**
	 * Le « + » de saisie dans la tête de la colonne, en bouton rond sans libellé : « Saisir » écrit en entier y
	 * pousserait le nom de la structure d'une ligne. Il ouvre sous lui l'éventail du « + » de la rangée, qui reste
	 * dans la page, puisqu'il porte l'éventail et le champ, mais que la colonne masque (`template-structure.css`).
	 */
	protected function getNavEntry(): string {

		if($this->hasEntry() === FALSE) {
			return '';
		}

		$h = '<a class="btn btn-primary structure-nav-entry" data-entry-create data-dropdown-id="entry-create">';
			$h .= '<span class="structure-nav-section-icon">'.\Asset::icon('plus-lg').'</span>';
		$h .= '</a>';

		return $h;

	}

	/**
	 * Le compte et son menu, ou l'inscription et la connexion. `$dropdown` place le menu : sous la barre
	 * du haut, au-dessus du pied de la colonne.
	 */
	protected function getNavAccount(string $dropdown): string {

		if($this->data->isLogged) {

			$h = '<div class="nav-account structure-nav-account">';

				$h .= $this->getUserButton($dropdown);

				$h .= $this->getUserMenu($this->data);

			$h .= '</div>';

		} else {

			$redirect = $this->getNavAccountRedirect();
			$arguments = ($redirect === NULL) ? '' : '?redirect='.urlencode($redirect);

			$h = '<div class="structure-nav-account">';
				$h .= '<a href="'.Lime::getUrl().'/inscription'.$arguments.'" class="nav-item">'.s("Inscription").'</a>';
			$h .= '</div>';

			$h .= '<div class="structure-nav-account">';
				$h .= '<a href="/user/log:form'.$arguments.'" class="nav-item">'.s("Connexion").'</a>';
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * L'adresse où l'inscription et la connexion ramènent un visiteur, ou NULL pour leur arrivée ordinaire.
	 */
	protected function getNavAccountRedirect(): ?string {
		return NULL;
	}

	/**
	 * La couleur du collectif sur `<body>`, où la barre du bas et la feuille tirent leur univers (`--domain`,
	 * `template-structure.css`) : le cadre se calcule sur `<body>`, aucun nœud plus bas ne la lui ferait
	 * remonter. Elle vit dans l'en-tête et non sur `<body>`, qu'une navigation ajax ne remplace pas : l'en-tête
	 * se réécrit dès qu'on quitte la structure, et la couleur part avec lui. `$media` borne la règle à une
	 * largeur, pour un gabarit qui ne la lit qu'au téléphone.
	 */
	protected function getBodyColor(string $color, string $media = ''): string {

		if($color === '') {
			return '';
		}

		$rule = 'body[data-template~="structure-phone"] { '.$color.' }';

		return '<style>'.(($media === '') ? $rule : '@media '.$media.' { '.$rule.' }').'</style>';

	}

	protected function getSectionGestures(): string {
		return \structure\StructureUi::getSectionGestures();
	}

	// La liste s'ouvre aussi sur une seule structure quand elle mène à la communauté.
	protected function hasSelector(): bool {
		return (
			$this->data->nStructureUser > 1 or
			\main\ForumLib::isOpen(\user\ConnectionLib::getOnline())
		);
	}

	/**
	 * Le nom de la structure dans la barre du haut ouvre la liste, chargée à l'ouverture dans une
	 * coquille rendue à part : `Lime.Dropdown` la retrouve par son identifiant, où qu'elle soit dans la
	 * page. Pas de `data-dropdown` : c'est `selector.js` qui ouvre,
	 * une fois la liste arrivée, parce que `Lime.Dropdown` la place d'après sa taille à l'ouverture.
	 */
	protected function getSelectorTrigger(): string {
		return attr('data-structure-selector', \structure\SelectorUi::url($this->data->eStructure)).' '.attr('data-structure-sections', implode(' ', \dashboard\DashboardSetting::SECTIONS)).' data-dropdown-id="structure-selector"';
	}

	protected function getSelectorIcon(): string {
		return '<span class="structure-nav-switch-icon">'.\Asset::icon('chevron-down').'</span>';
	}

	protected function getSelector(): string {
		return new \structure\SelectorUi()->getShell();
	}

}
?>
