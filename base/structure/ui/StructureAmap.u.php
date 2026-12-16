<?php
namespace structure;

class StructureAmapUi implements StructureCommonUi {

	public function getCreateForm(\util\FormUi $form, Structure $eStructure): string {

		$h = $form->asteriskInfo();

		// Sous circuitscourts.fr, le nom du logiciel n'est pas celui du site où l'AMAP se crée : ni le titre ni la phrase ne le citent.
		$isSessionHost = \Lime::isSessionHost(\Lime::getServerName());

		$h .= \main\DesignUi::getStartPoster(
			title: $isSessionHost ? s("Votre AMAP") : s("Votre AMAP sur {siteName}"),
			word: s("AMAP"),
			content: '<p>'.($isSessionHost ?
				s("Votre AMAP gère ses adhérents et leurs contrats, et organise la relation avec ses producteurs.") :
				s("Votre AMAP gère sur {siteName} ses adhérents et leurs contrats, et organise la relation avec ses producteurs.")).'</p>'
		);
		
		$h .= $form->hidden('type', \structure\Structure::AMAP);
		$h .= $form->dynamicGroups($eStructure, ['name*', 'legalEmail*', 'legalCountry']);
		// Le jour de distribution, que l'AMAP choisit en naissant (`\amap\ConfigurationLib::buildForStructure()`).
		$h .= $form->dynamicGroups(new \amap\Configuration(), ['day*']);

		$h .= $form->group(
			content: $form->submit(s("Créer l'AMAP"), ['data-waiter' => s("Création en cours")])
		);

		return $h;

	}

	public function getCreateTitle(Structure $eStructure): string {

		return s("Créer une AMAP");

	}

	/**
	 * La rangée de l'AMAP en vue groupe, sur les menus que `MenuLib::getAmapGroupMenus()` ouvre au
	 * compte connecté. Un menu mène à sa première page. Un menu de plusieurs pages porte `tabbed` :
	 * ses pages se rendent en onglets de tête de chacune d'elles (`getGroupPageTabs()`). Aucun n'ouvre
	 * de liste depuis son onglet, la rangée et la feuille du téléphone gardant une rubrique par rang.
	 *
	 * Un menu d'une seule page n'a pas d'onglets de tête, qui n'y choisiraient rien : l'onglet y mène, et
	 * la page prend le nom du menu pour titre. Mon espace n'en a pas non plus : sa première page porte
	 * les autres en onglets de tête.
	 *
	 * Hors du bureau, Mon espace est tout ce que le compte a : un onglet seul, déjà choisi, ne mènerait
	 * nulle part, et la rangée ne se rend que pour le référent, qui y trouve aussi « Mes producteurs ».
	 *
	 * @return array [clé => ['href', 'navigation', 'label', 'end', 'pages' => [page => ['href', 'navigation', 'label']], 'tabbed' si elles se rendent en onglets de tête]]
	 */
	public function getGroupTabs(Structure $eStructure, array $menus): array {

		if(
			$eStructure->canManage() === FALSE and
			array_key_exists('amap-referent-space', $menus) === FALSE
		) {
			return [];
		}

		$tabs = [];

		foreach($menus as $menu => $pages) {

			$tabsPage = [];

			foreach($pages as $page) {
				$tabsPage[$page] = [
					'href' => $this->getGroupPageUrl($eStructure, $menu, $page),
					'navigation' => $this->getGroupPageNavigation($menu, $page),
					'label' => $this->getGroupPageLabel($eStructure, $menu, $page)
				];
			}

			$tabs[$menu] = [
				'label' => $this->getGroupMenuLabel($menu),
				'href' => ($tabsPage === []) ? $this->getGroupMenuUrl($eStructure, $menu) : $tabsPage[array_key_first($tabsPage)]['href'],
				'navigation' => ($tabsPage === []) ? '' : $tabsPage[array_key_first($tabsPage)]['navigation'],
				'end' => FALSE,
				'pages' => $tabsPage
			];

			if(
				$menu !== 'amap-space' and
				count($tabsPage) > 1
			) {
				$tabs[$menu]['tabbed'] = TRUE;
			}

		}

		return $tabs;

	}

	/**
	 * Les pages du menu ouvert en `.tab-item`, la page ouverte choisie, sur le tableau de
	 * `getGroupTabs()`. Rend la chaîne vide hors d'un menu `tabbed` et hors de ses pages.
	 */
	public function getGroupPageTabs(array $tabs, string $nav, string $subNav): string {

		if(
			isset($tabs[$nav]['tabbed']) === FALSE or
			array_key_exists($subNav, $tabs[$nav]['pages']) === FALSE
		) {
			return '';
		}

		$h = '';

		foreach($tabs[$nav]['pages'] as $page => $tabPage) {
			$h .= '<a href="'.$tabPage['href'].'"'.$tabPage['navigation'].' class="tab-item'.($page === $subNav ? ' selected' : '').'"><span class="tab-item-name">'.$tabPage['label'].'</span></a>';
		}

		return $h;

	}

	/**
	 * Les jetons de la barre du bas (`StructureCommunityUi::getBarTabs()`), sur les menus du bureau
	 * (`getGroupTabs()`), `$nav` étant le menu de l'écran et `$subNav` sa page : l'accueil sous son nom et non sous
	 * la maison, un jeton portant déjà son icône. Le gabarit les rend (`AmapTemplate`), et la réponse qui change
	 * les pages d'un menu les redessine (`amap/configuration.v.php`).
	 *
	 * Producteurs mène à sa liste sans feuille, ses autres pages se choisissant dans les onglets de tête de
	 * la page (`getGroupPageTabs()`) : une feuille qui les répète ajoutait un écran entre le jeton et la liste
	 * (décidé le 2026-11-14).
	 */
	public function getBarTabs(array $tabs, string $nav, string $subNav): array {

		$rubrics = [];

		foreach($tabs as $menu => $tab) {
			$rubrics[$menu] = [
				'href' => $tab['href'],
				'navigation' => $tab['navigation'],
				'label' => ($menu === 'amap-dashboard') ? s("Accueil") : $tab['label'],
				'icon' => \Asset::icon(self::getGroupTabIcon($menu)),
				'pages' => ($menu === 'amap-producer') ? [] : $tab['pages'],
			];
		}

		return StructureCommunityUi::getBarTabs($rubrics, $nav, $subNav);

	}

	/** La maison du bandeau est une icône seule : la barre du bas, où chaque jeton porte son icône, la nomme « Accueil » (`getBarTabs()`). */
	protected function getGroupMenuLabel(string $menu): string {

		return match($menu) {
			'amap-dashboard' => \Asset::icon('house-fill'),
			'amap-distribution' => s("Distributions"),
			'amap-producer' => s("Producteurs"),
			'amap-customer' => s("Adhérents"),
			'amap-website' => s("Site internet"),
			'amap-mailing' => s("E-mailing"),
			'amap-space' => s("Mon espace"),
			'settings' => s("Paramètres"),
			'amap-referent-space' => s("Mes producteurs"),
		};

	}

	/**
	 * La vignette de la bande claire d'un écran de l'AMAP, l'icône du menu ouvert. Un écran qui
	 * n'ouvre aucun menu, comme les notifications ou le partage d'un contrat, n'a pas de vignette.
	 */
	public static function getGroupTabIcon(?string $nav): string {

		return match($nav) {
			NULL => '',
			'amap-dashboard' => 'house-fill',
			'amap-distribution' => 'calendar-week',
			'amap-producer', 'amap-referent-space' => 'producer-fill',
			'amap-website', 'amap-mailing' => 'megaphone',
			'amap-customer' => 'people-fill',
			'amap-space' => 'person-fill',
			'settings' => 'gear-fill',
		};

	}

	protected function getGroupMenuUrl(Structure $eStructure, string $menu): string {

		return match($menu) {
			'amap-dashboard' => StructureUi::urlAmapDashboard($eStructure),
			'amap-referent-space' => StructureUi::urlAmapProducers($eStructure),
			'amap-mailing' => $this->getCommunicationEntry($eStructure, 'mailing')['url'],
			'settings' => StructureUi::urlAmapSettings($eStructure),
		};

	}

	protected function getGroupPageUrl(Structure $eStructure, string $menu, string $page): string {

		return match($menu) {

			'amap-distribution' => match($page) {
				'distribution' => StructureUi::urlAmapDistributions($eStructure),
			},

			'amap-producer' => match($page) {
				'producer' => StructureUi::urlAmapProducers($eStructure),
				'contract' => StructureUi::urlAmapContracts($eStructure),
				'wallet' => StructureUi::urlAmapWallets($eStructure),
				'referent' => StructureUi::urlAmapReferents($eStructure),
			},

			'amap-customer' => match($page) {
				'customer' => StructureUi::urlAmapCustomers($eStructure),
				'membershipRequest' => \amap\MembershipRequestUi::urlList($eStructure),
				'duty' => \amap\DutyUi::urlList($eStructure),
			},

			// Les onglets de Mon espace, dont la rangée de tête lit les mêmes adresses.
			'amap-space' => \amap\HomeUi::urlSpace($eStructure, $page),

			// Le site se gère sous circuitscourts.fr, qui sert ses pages au bureau. La page des producteurs sur
			// circuitscourts.fr se règle sur www, où le compte connecté passe avec elle.
			'amap-website' => match($page) {
				'website' => $this->getCommunicationEntry($eStructure, $page)['url'],
				'local' => \user\PassageUi::urlRelative($this->getCommunicationEntry($eStructure, $page)['url']),
			},

		};

	}

	protected function getGroupPageNavigation(string $menu, string $page): string {

		return match($menu) {
			'amap-website' => match($page) {
				'website' => '',
				'local' => \user\PassageUi::getNavigation(),
			},
			'amap-dashboard', 'amap-distribution', 'amap-producer', 'amap-customer', 'amap-mailing', 'amap-space', 'settings', 'amap-referent-space' => '',
		};

	}

	protected function getGroupPageLabel(Structure $eStructure, string $menu, string $page): string {

		return match($menu) {

			'amap-distribution' => match($page) {
				'distribution' => s("Distributions"),
			},

			'amap-producer' => match($page) {
				'producer' => s("Liste"),
				'contract' => s("Contrats"),
				'wallet' => s("Cagnottes"),
				'referent' => s("Référents"),
			},

			'amap-customer' => match($page) {
				'customer' => s("Liste"),
				'membershipRequest' => s("Demandes d'adhésion"),
				'duty' => s("Permanences"),
			},

			'amap-space' => \amap\HomeUi::getSpaceLabel($page, $eStructure->conf(\amap\Configuration::class)->hasFeature('membership')),

			'amap-website' => match($page) {
				'website', 'local' => $this->getCommunicationEntry($eStructure, $page)['label'],
			},

		};

	}

	// Le site, l'e-mailing et ce qu'un package ajoute à Communication restent rangés sous Communication dans
	// le menu d'une ferme, dont `MenuUi` et les observateurs (`getCategoryUrls()`) tiennent l'adresse et le nom.
	protected function getCommunicationEntry(Structure $eStructure, string $page): array {
		return new MenuUi()->getEntry($eStructure, 'communications/'.$page);
	}

	// La place du membre dans l'AMAP, sans les gestes d'un groupe : on n'y entre et on n'en sort que par le bureau.
	public static function getMemberRole(Structure $eStructure, Member $eMember): string {
		return s("Vous êtes {role} de {this}", ['role' => encode($eMember['role']['name']), 'this' => self::getText($eStructure, 'this')]);
	}

	/**
	 * Les lignes de la pesée de la fermeture : ce qui est retiré à toute AMAP, puis la boutique, le domaine
	 * et Stripe pour celle qui les a (`amap\CloseLib::fillRemoves()`).
	 */
	protected function getCloseRemoves(array $removes): array {

		$lines = [
			['icon' => 'person-x', 'text' => s("<b>L'AMAP</b> est retirée des espaces de son équipe, de ses producteurs et de ses adhérents.")]
		];

		if($removes['shop'] and $removes['domain']) {
			$lines[] = ['icon' => 'shop', 'text' => s("<b>Sa boutique</b> est supprimée et le domaine de son site est retiré.")];
		} else if($removes['shop']) {
			$lines[] = ['icon' => 'shop', 'text' => s("<b>Sa boutique</b> est supprimée.")];
		} else if($removes['domain']) {
			$lines[] = ['icon' => 'globe', 'text' => s("<b>Le domaine de son site</b> est retiré.")];
		}

		if($removes['stripe']) {
			$lines[] = ['icon' => 'plug', 'text' => s("<b>Sa connexion à Stripe</b> est coupée.")];
		}

		return $lines;

	}

	/**
	 * Fermer l'AMAP, quand plus rien ne la retient (`Structure::acceptCloseIdle()`) : elle est finie dans
	 * le même geste (`amap\CloseLib::finish()`). Le panneau ne porte ni chiffre ni pastille « Définitif » :
	 * rien ne rouvre une AMAP, mais ses données sont conservées.
	 *
	 * Tant qu'une livraison à venir ou un règlement attendu la retient, il s'ouvre quand même, sans
	 * bouton : il dit ce qui retient, producteur par producteur, comme la signature d'une souscription
	 * sans place (`amap\SubscriptionUi::sign()`) dit son refus à la place du formulaire.
	 */
	public function breakClose(Structure $eStructure): \Panel {

		$title = static::getText($eStructure, 'delete');

		if($eStructure->acceptCloseIdle() === FALSE) {

			$refusals = [];

			if($eStructure['amapServing']['subscriptions'] > 0) {
				$refusals[] = s("Des souscriptions ont encore des livraisons à venir. L'AMAP pourra être fermée à partir du {date}.", ['date' => \util\DateUi::numeric($eStructure['amapClosableFrom'], \util\DateUi::DATE)]);
			}

			if($eStructure['amapServing']['unpaid']) {
				$refusals[] = s("Un règlement au moins est encore attendu. L'AMAP pourra être fermée quand tout sera noté réglé.");
			}

			return new \Panel(
				id: 'panel-break-close',
				title: $title,
				subTitle: encode($eStructure['name']),
				body: '<div class="util-block-info"><p>'.implode('</p><p>', $refusals).'</p></div>'.new \amap\ProducerUi()->getCloseServing($eStructure)
			);

		}

		return new \Panel(
			id: 'panel-break-close',
			title: $title,
			subTitle: encode($eStructure['name']),
			body: \main\DesignUi::getWeigh(
				'danger',
				'door-closed',
				s("Fermer l'AMAP {name}", ['name' => encode($eStructure['name'])]),
				NULL,
				$this->getCloseRemoves($eStructure['amapCloseRemoves']),
				[],
				NULL
			),
			footer: '<a data-ajax="/structure/structure:doClose" post-id="'.$eStructure['id'].'" class="btn btn-danger">'.$title.'</a>'
		);

	}

	/**
	 * La ligne d'une AMAP fermée pour son équipe, là où la fermeture ne se propose plus : le tableau de
	 * bord, Paramètres et le profil. Elle dit ce qui la retient encore (`amapServing`, posé par
	 * `amap\CloseLib::fillServing()`) et ce qui suit. Le producteur qui livre encore une AMAP qu'il a
	 * quittée, ou qui est fermée, en lit la jumelle (`amap\HomeUi::getProducerLine()`).
	 */
	public static function getClosedLine(Structure $eStructure): string {

		$serving = $eStructure['amapServing'];

		if(
			$serving['until'] !== NULL and
			$serving['unpaid']
		) {
			$text = p(
				"L'AMAP est fermée. Elle sert encore {value} souscription jusqu'au {date}, puis elle reste ouverte tant qu'un règlement y est attendu.",
				"L'AMAP est fermée. Elle sert encore {value} souscriptions jusqu'au {date}, puis elle reste ouverte tant qu'un règlement y est attendu.",
				$serving['subscriptions'],
				['date' => \util\DateUi::numeric($serving['until'], \util\DateUi::DATE)]
			);
		} else if($serving['until'] !== NULL) {
			$text = p(
				"L'AMAP est fermée. Elle sert encore {value} souscription jusqu'au {date}, puis elle sera retirée de vos espaces.",
				"L'AMAP est fermée. Elle sert encore {value} souscriptions jusqu'au {date}, puis elle sera retirée de vos espaces.",
				$serving['subscriptions'],
				['date' => \util\DateUi::numeric($serving['until'], \util\DateUi::DATE)]
			);
		} else if($serving['unpaid']) {
			$text = s("L'AMAP est fermée. Elle reste ouverte tant qu'un règlement y est attendu, puis elle sera retirée de vos espaces.");
		} else {
			$text = s("L'AMAP est fermée. Plus rien n'y court, et elle sera retirée de vos espaces cette nuit.");
		}

		return \main\DesignUi::getCallout('info', $text);

	}

	public static function getWelcomeMascot(): string {
		return 'escargot';
	}

	public static function getText(Structure $eStructure, string $text, mixed $value = 1): string {

		return match($text) {

			'of' => s("de l'AMAP"),
			'one' => s("une AMAP"),
			'the' => s("l'AMAP"),
			'this' => s("cette AMAP"),
			'your' => s("votre AMAP"),

			// « AMAP » ne prend pas de s : c'est un sigle, et la convention du produit le garde invariable.
			'my' => \p("Mon AMAP", "Mes AMAP", $value),

			'propertyLogo' => s("Logo de l'AMAP"),
			'propertyBanner' => s("Bandeau de l'AMAP"),
			'propertyName' => s("Nom de l'AMAP"),
			'propertyIsLegal' => throw new \UnsupportedException(),
			'propertyLegalEmail' => s("Adresse e-mail de l'AMAP"),
			'propertyPresentation' => s("Présentation de l'AMAP"),

			'updateLegal' => throw new \UnsupportedException(),

			'inviteAdmin' => '<p>'.s("Un administrateur tient l'AMAP comme vous, avec ses adhérents, ses adhésions, ses producteurs, ses distributions et ses permanences. Il peut aussi vous retirer du bureau.").'</p><p>'.s("N'invitez que des personnes qui administrent l'AMAP.").'</p>',

			'settingsGeneral' => s("Profil"),

			'delete' => s("Fermer l'AMAP")

		};

	}

	public function getSettingsCustomers(Structure $eStructure): string {

		// L'export et l'import des adhérents sont des pages de l'AMAP et de la vente : sans l'application, ces
		// adresses ne mènent nulle part.
		if(StructureSetting::hasCommercialisationApp() === FALSE) {
			return '';
		}

		$h = '<div class="util-cards util-cards-2">';

			$h .= \main\DesignUi::getDeckEntry('/amap/csv:exportCustomers?id='.$eStructure['id'], 'people-fill', 'commercialisation', s("Exporter les adhérents"), download: TRUE);
			$h .= \main\DesignUi::getDeckEntry('/selling/csv:importCustomers?id='.$eStructure['id'], 'people-fill', 'commercialisation', s("Importer des adhérents"));

		$h .= '</div>';

		return $h;

	}

}
?>
