<?php
namespace website;

class ManageUi {

	public function __construct() {

		\Asset::css('website', 'manage.css');
		\Asset::lib('util', 'Sortable-1.11.0.js');
		\Asset::js('website', 'manage.js');

	}

	public function create(\structure\Structure $eStructure, ?string $name): string {

		$start = '<p>'.s("Vous créez ici un site internet simple, que vous mettez à jour vous-même.").'</p>';
		$start .= '<ul>';
			$start .= '<li>'.s("Créez un nombre illimité de pages").'</li>';
			$start .= '<li>'.s("Publiez les actualités de votre activité").'</li>';
			$start .= '<li>'.s("Intégrez vos boutiques en ligne").'</li>';
			$start .= '<li>'.s("Compatibilité avec les ordinateurs et les mobiles").'</li>';
		$start .= '</ul>';

		$h = \main\DesignUi::getStartPoster(
			title: s("Créez facilement votre site internet avec {siteName}"),
			word: s("site internet"),
			content: $start,
			tools: [
				['hand-thumbs-up', s("Facile à mettre à jour"), s("Vous ajoutez autant de pages et d'actualités que vous voulez, lisibles sur ordinateur et sur mobile."), 'commercialisation'],
				['shop', s("Vos boutiques dans votre site"), s("Vos boutiques en ligne prennent place dans les pages de votre site."), 'commercialisation'],
			],
			toolsLayout: 'cards'
		);

		$h .= $this->getCreateForm($eStructure, $name);

		return $h;

	}

	/**
	 * Le formulaire qui démarre le site, sous l'affiche de `create()` ou dans la mise en route de
	 * l'AMAP. Celle-ci range le bouton parmi les gestes de son étape (`$buttons`, vide quand il est
	 * seul) ; sans eux, il garde sa place sous les champs.
	 */
	public function getCreateForm(\structure\Structure $eStructure, ?string $name, ?string $buttons = NULL): string {

		$form = new \util\FormUi();

		$eWebsite = new Website([
			'structure' => $eStructure,
			'name' => $name,
			'eWebsiteDomain' => new \reference\WebsiteDomain([
				'structure' => $eStructure
			])
		]);

		$h = $form->openAjax('/website/manage:doCreate');

			$h .= $form->hidden('structure', $eStructure['id']);

			$h .= $form->dynamicGroups($eWebsite['eWebsiteDomain'], ['internalDomain*']);
			$h .= $form->dynamicGroups($eWebsite, ['name*', 'description']);

			$h .= ($buttons === NULL)
				? $form->group(content: $form->submit(s("Démarrer le site internet")))
				: '<div class="flex-buttons mt-1">'.$form->submit(s("Démarrer le site internet")).$buttons.'</div>';

		$h .= $form->close();

		return $h;

	}

	public function update(Website $eWebsite): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/website/manage:doUpdate');

			$h .= $form->hidden('structure', $eWebsite['structure']);
			$h .= $form->hidden('id', $eWebsite['id']);

			$h .= $form->group(
				s("Logo").\util\FormUi::info(s("Affiché en haut de toutes les pages du site, à la place du titre")),
				new \media\WebsiteLogoUi()->getCamera($eWebsite, size: '6rem')
			);

			$h .= $form->group(
				s("Icône").\util\FormUi::info(s("La petite image affichée par le navigateur dans son onglet et dans les favoris")),
				new \media\WebsiteFaviconUi()->getCamera($eWebsite, size: '3rem')
			);

			$h .= $form->group(
				s("Bandeau").\util\FormUi::info(s("Le titre de la page sera incrusté dans ce bandeau qui sera affiché en haut de toutes les pages du site qui n'ont pas de bandeau personnalisé")),
				new \media\WebsiteBannerUi()->getCamera($eWebsite, width: '24rem', height: '8rem')
			);

			$h .= $form->dynamicGroups($eWebsite['eWebsiteDomain'], ['internalDomain', 'domain']);
			$h .= $form->dynamicGroups($eWebsite, ['name', 'description']);

			$h .= $form->dynamicGroups($eWebsite, ['footer']);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-website-update',
			title: s("Paramétrer le site internet"),
			body: $h,
			close: 'reload'
		);

	}

	public function contact(Website $eWebsite): \Panel {

		$structureEmail = $eWebsite['structure']['legalEmail'];

		$h = '<p>'.s("Chaque message laissé par ce formulaire vous arrive par e-mail.").'</p>';

		$h .= '<dl class="util-presentation util-presentation-1 mb-2">';
			$h .= '<dt>'.s("Adresse e-mail de la structure").'</dt>';
			$h .= '<dd>'.($structureEmail ?? s("non renseignée")).'</dd>';
			$h .= '<dt>'.s("Site internet de la structure").'</dt>';
			$h .= '<dd>'.\website\WebsiteUi::link($eWebsite).'</dd>';
		$h .= '</dl>';

		if($structureEmail === NULL) {

			$h .= '<div class="util-block-todo">';
				$h .= '<p>'.s("Pour intégrer un formulaire de contact sur votre site internet, renseignez d'abord l'adresse e-mail de votre structure.").'</p>';
				$h .= '<a href="/structure/structure:update?id='.$eWebsite['structure']['id'].'" class="btn">'.s("Configurer maintenant").'</a>';
			$h .= '</div>';

		} else {

			$h .= '<p>'.s("Pour réaliser l'intégration du formulaire, il vous suffit d'ajouter le code ci-dessous sur n'importe quelle page de votre site").'</p>';

			$h .= '<code>@contactForm</code>';

			$h .= '<br/>';

			$h .= '<h3>'.s("Rendu sur votre site internet").'</h3>';

			$h .= '<div class="util-block-info">';
				$h .= s("L'envoi du message est volontairement désactivé sur cette page de rendu.");
			$h .= '</div>';

			$h .= '<div>';
				$h .= new ContactUi()->getForm($eWebsite, TRUE);
			$h .= '</div>';

		}

		return new \Panel(
			id: 'panel-website-contact',
			title: s("Intégrer un formulaire de contact"),
			body: $h
		);

	}

	public function newsletter(Website $eWebsite): \Panel {

		$structureEmail = $eWebsite['structure']['legalEmail'];

		$h = '<p>'.s("Chaque inscription vous arrive par e-mail et rejoint <link>vos contacts</link>.", ['link' => '<a href="'.\structure\StructureUi::urlCommunicationsContact($eWebsite['structure']).'">']).'</p>';

		$h .= '<dl class="util-presentation util-presentation-1 mb-2">';
			$h .= '<dt>'.s("Adresse e-mail de la structure").'</dt>';
			$h .= '<dd>'.($structureEmail ?? s("non renseignée")).'</dd>';
			$h .= '<dt>'.s("Site internet de la structure").'</dt>';
			$h .= '<dd>'.\website\WebsiteUi::link($eWebsite).'</dd>';
		$h .= '</dl>';

		if($structureEmail === NULL) {

			$h .= '<div class="util-block-todo">';
				$h .= '<p>'.s("Pour intégrer un formulaire d'inscription à votre lettre d'information sur votre site internet, renseignez d'abord l'adresse e-mail de votre structure.").'</p>';
				$h .= '<a href="/structure/structure:update?id='.$eWebsite['structure']['id'].'" class="btn">'.s("Configurer maintenant").'</a>';
			$h .= '</div>';

		} else {

			$h .= '<p>'.s("Pour réaliser l'intégration du formulaire, il vous suffit d'ajouter le code ci-dessous sur n'importe quelle page de votre site").'</p>';

			$h .= '<code>@newsletterForm</code>';

			$h .= '<br/>';

			$h .= '<h3>'.s("Rendu sur votre site internet").'</h3>';

			$h .= '<div class="util-block-info">';
				$h .= s("La validation du formulaire est volontairement désactivée sur cette page de rendu.");
			$h .= '</div>';

			$h .= '<div>';
				$h .= new NewsletterUi()->getForm($eWebsite, TRUE);
			$h .= '</div>';

		}

		return new \Panel(
			id: 'panel-website-newsletter',
			title: s("Intégrer un formulaire d'inscription à votre lettre d'information"),
			body: $h
		);

	}

	public function displayTitle(Website $eWebsite, int $level = 1): string {

		$items = '<a href="/website/manage:update?structure='.$eWebsite['structure']['id'].'&id='.$eWebsite['id'].'" class="dropdown-item">'.s("Paramétrer le site").'</a>';
		$items .= '<a href="'.WebsiteUi::url($eWebsite['eWebsiteDomain'], internalDomain: TRUE).'?customize=1" class="dropdown-item">'.s("Personnaliser l'apparence du site").$this->getDesignStamp($eWebsite, menu: TRUE).'</a>';
		$items .= match($eWebsite['eWebsiteDomain']['status']) {
			\reference\WebsiteDomain::INACTIVE => '<a data-ajax="/website/manage:doUpdateStatus" post-structure="'.$eWebsite['structure']['id'].'" post-id="'.$eWebsite['id'].'" post-status="'.\reference\WebsiteDomain::ACTIVE.'" class="dropdown-item" data-confirm="'.s("Le site sera rendu accessible au public, voulez-vous continuer ?").'">'.s("Mettre en ligne le site").'</a>',
			\reference\WebsiteDomain::ACTIVE => '<a data-ajax="/website/manage:doUpdateStatus" post-structure="'.$eWebsite['structure']['id'].'" post-id="'.$eWebsite['id'].'" post-status="'.\reference\WebsiteDomain::INACTIVE.'" class="dropdown-item" data-confirm="'.s("Le site deviendra inaccessible au public, voulez-vous continuer ?").'">'.s("Mettre hors ligne le site").'</a>'
		};
		$items .= '<div class="dropdown-subtitle">'.s("Intégrer un formulaire sur le site internet").'</div>';
		$items .= '<a href="/website/manage:contact?structure='.$eWebsite['structure']['id'].'&id='.$eWebsite['id'].'" class="dropdown-item">'.\Asset::icon('arrow-right').' '.s("Formulaire de contact").'</a>';
		if(\structure\StructureSetting::hasMailPackage()) {
			$items .= '<a href="/website/manage:newsletter?structure='.$eWebsite['structure']['id'].'&id='.$eWebsite['id'].'" class="dropdown-item">'.\Asset::icon('arrow-right').' '.s("Formulaire d'inscription à votre lettre d'information").'</a>';
		}
		if(\structure\StructureSetting::hasCommercialisationApp()) {
			$items .= new \amap\WidgetUi()->getManageLinks($eWebsite);
		}
		$items .= '<div class="dropdown-divider"></div>';
		$items .= '<div class="dropdown-subtitle">'.\Asset::icon('exclamation-circle').'  '.s("Zone de danger").'  '.\Asset::icon('exclamation-circle').'</div>';
		$items .= '<a data-ajax="/website/manage:doDelete" post-structure="'.$eWebsite['structure']['id'].'" post-id="'.$eWebsite['id'].'" class="dropdown-item" data-confirm="'.s("Le site ainsi que toutes les données seront supprimées, êtes-vous sûr de vouloir continuer ?").'">'.s("Supprimer définitivement le site").'</a>';

		return \main\DesignUi::getPageHeader(
			s("Site internet"),
			logo: new \media\WebsiteLogoUi()->getCamera($eWebsite, size: '5rem'),
			settings: \main\DesignUi::getGear($items, s("Site internet")),
			level: $level
		);

	}

	public function display(Website $eWebsite): string {

		$eWebsiteDomain = $eWebsite['eWebsiteDomain'];

		$h = '';

		if(
			$eWebsiteDomain['domain'] !== NULL and
			$eWebsiteDomain['domainStatus'] !== \reference\WebsiteDomain::PINGED_SECURED
		) {

			$analyze = analyze_url('https://'.$eWebsiteDomain['domain']);

			$h .= '<div class="util-block-info">';
				$h .= '<h4>'.s("Configurer votre nom de domaine {value}", encode($eWebsiteDomain['domain'])).'</h4>';
				$h .= '<p>'.s("Pour démarrer l'activation de votre nom de domaine, configurez les enregistrements DNS de votre nom de domaine pour qu'ils pointent vers {siteName} en utilisant un type <b>CNAME</b> :").'</p>';
				$h .= '<pre class="website-domain-dns text-break mb-1">';
					$h .= '<b>www 10800 IN CNAME www.'.\Lime::getDomain().'.</b>';
				$h .= '</pre>';
				$h .= '<p>'.s("Le plus souvent, le fournisseur chez qui vous avez acheté votre nom de domaine vous propose un formulaire simplifié pour ajouter un type <b>CNAME</b>. Si vous n'êtes pas à l'aise avec ces instructions, nous vous conseillons de vous faire aider. Une fois les DNS modifiés et propagés, la configuration de votre nom de domaine se terminera automatiquement. Cette étape peut prendre plusieurs heures. Il est possible de demander de l'aide sur le <b>Discord</b> de {siteName}.").'</p>';
				$h .= '<p>'.s("Pour configurer votre domaine principal <b>{value}</b> vers votre site, vous pouvez utiliser une redirection, fonctionnalité proposée par la plupart des fournisseurs de noms de domaine.", $analyze['domain']).'</p>';
			$h .= '</div>';

		}

		$h .= '<div class="util-block stick-xs mb-2">';
			$h .= '<dl class="util-presentation util-presentation-2">';
				$h .= '<dt>'.s("Adresse du site").'</dt>';
				$h .= '<dd class="util-presentation-fill">';
					$h .= '<a href="'.WebsiteUi::url($eWebsiteDomain).'" id="website-url">'.WebsiteUi::url($eWebsiteDomain).'</a>';
					$h .= ' <a class="btn btn-sm btn-outline-primary dropdown-toggle" data-dropdown="bottom-start">'.\Asset::icon('share').' '.s("Partager").'</a>';
					$h .= '<div class="dropdown-list">';
						$h .= \util\TextUi::copy('#website-url', s("Lien copié"), s("Copier le lien"), 'dropdown-item', icon: FALSE);
						$h .= '<a href="/website/manage:qrCode?structure='.$eWebsite['structure']['id'].'&id='.$eWebsite['id'].'" class="dropdown-item">'.s("Télécharger un QR code").'</a>';
					$h .= '</div>';
				$h .= '</dd>';
				$h .= '<dt>'.s("Statut").'</dt>';
				$h .= '<dd>';
					$h .= match($eWebsiteDomain['status']) {
						\reference\WebsiteDomain::ACTIVE => '<span class="color-success">'.\Asset::icon('check-lg').' '.s("Site en ligne").'</span>',
						\reference\WebsiteDomain::INACTIVE => '<span class="color-muted">'.\Asset::icon('pause-fill').' '.s("Site hors ligne").'</span>'
					};
				$h .= '</dd>';
				$h .= '<dt>'.s("Nom de domaine").'</dt>';
				$h .= '<dd class="website-info-domain">';
					if($eWebsiteDomain['domain'] === NULL) {
						$h .= '<a href="/website/manage:update?structure='.$eWebsite['structure']['id'].'&id='.$eWebsite['id'].'">'.s("Configurer").'</a>';
					} else {
						if($eWebsiteDomain['domainStatus'] !== \reference\WebsiteDomain::PINGED_SECURED) {
							$h .= encode($eWebsiteDomain['domain']).' ';
						}
						$h .= match($eWebsiteDomain['domainStatus']) {
							\reference\WebsiteDomain::FAILURE_UNSECURED => \Asset::icon('chevron-right').' <b class="color-danger">'.s("Non actif - Impossible d'atteindre le nom de domaine").'</b>',
							\reference\WebsiteDomain::FAILURE_SECURED => \Asset::icon('chevron-right').' <b class="color-danger">'.s("Non actif - Impossible de sécuriser le nom de domaine").'</b>',
							\reference\WebsiteDomain::FAILURE_CERTIFICATE_CREATED => \Asset::icon('chevron-right').' <b class="color-danger">'.s("Non actif - Impossible de créer le certificat de sécurité").'</b>',
							\reference\WebsiteDomain::PENDING => \Asset::icon('chevron-right').' <b>'.s("Non actif - En cours de configuration").'</b>',
							\reference\WebsiteDomain::CONFIGURED_UNSECURED => \Asset::icon('chevron-right').' <b>'.s("Non actif - Vérification du domaine").'</b>',
							\reference\WebsiteDomain::CONFIGURED_SECURED => \Asset::icon('chevron-right').' <b>'.s("Non actif - Vérification du domaine sécurisé").'</b>',
							\reference\WebsiteDomain::CERTIFICATE_CREATED => \Asset::icon('chevron-right').' <b>'.s("Non actif - Sécurisation du domaine en cours").'</b>',
							\reference\WebsiteDomain::PINGED_UNSECURED => \Asset::icon('chevron-right').' <b>'.s("Non actif - Domaine vérifié et en attente de sécurisation").'</b>',
							\reference\WebsiteDomain::PINGED_SECURED => '<span class="color-success">'.\Asset::icon('check-lg').' '.s("Configuré").'</span>',
						};
						if(in_array($eWebsiteDomain['domainStatus'], [\reference\WebsiteDomain::FAILURE_UNSECURED, \reference\WebsiteDomain::FAILURE_CERTIFICATE_CREATED, \reference\WebsiteDomain::FAILURE_SECURED])) {

							if($eWebsiteDomain['domainTry'] >= WebsiteSetting::DOMAIN_MAX_TRY) {
								$h .= ' '.s("(nombre maximal de tentatives atteint)");
								$h .= ' <a data-ajax="/website/manage:doUpdateDomainTry" post-structure="'.$eWebsite['structure']['id'].'" post-id="'.$eWebsite['id'].'" post-domain-try="0" class="btn btn-outline-primary">'.s("Réessayer").'</a>';
							} else {
								$h .= ' '.s("(essai {current} / {max})", ['current' => $eWebsiteDomain['domainTry'], 'max' => WebsiteSetting::DOMAIN_MAX_TRY]);
							}

						}
					}
				$h .= '</dd>';
				$h .= '<dt>'.s("Titre du site").'</dt>';
				$h .= '<dd>';
					$h .= encode($eWebsite['name'] ?? '');
				$h .= '</dd>';
				$h .= '<dt>'.s("Icône").'</dt>';
				$h .= '<dd>';
					$h .= '<div>';
						$h .= new \media\WebsiteFaviconUi()->getCamera($eWebsite, size: '2rem');
					$h .= '</div>';
				$h .= '</dd>';
				$h .= '<dt>'.s("Description").'</dt>';
				$h .= '<dd class="util-presentation-fill">';
					if($eWebsite['description']) {
						$h .= '<span class="website-info-description">'.encode($eWebsite['description']).'</span>';
					}
				$h .= '</dd>';
			$h .= '</dl>';
		$h .= '</div>';

		$h .= $this->getAppearance($eWebsite);

		return $h;

	}

	// La carte ne paraît que lorsqu'elle sert (\main\CustomizeLib::getCard()).
	protected function getAppearance(Website $eWebsite): string {

		if($eWebsite['card'] === NULL) {
			return '';
		}

		$offer = fn() => encode(first(\structure\StructureUi::getObserverEntries('getFeatureOfferLinks', $eWebsite['structure'], \structure\Structure::FEATURE_DESIGN))['name']);

		[$title, $text] = match($eWebsite['card']['state']) {
			\main\CustomizeLib::NEW => [
				s("Personnalisez l'apparence de votre site"),
				s("+10 thèmes disponibles et des millions de combinaisons possibles !")
			],
			\main\CustomizeLib::ENDING => [
				s("Personnalisez l'apparence de votre site"),
				s("Le {date}, à la fin de votre offre {offer}, votre site reprendra l'apparence de base. Vos textes et vos photos ne changent pas.", ['date' => \util\DateUi::numeric($eWebsite['card']['date'], \util\DateUi::DATE), 'offer' => $offer()])
			],
			\main\CustomizeLib::ENDED => [
				s("Votre site a repris l'apparence de base"),
				s("Seuls le thème, les couleurs et les polices ont changé. Vos réglages reviennent avec l'offre {offer}.", ['offer' => $offer()])
			],
		};

		return \main\CustomizeUi::getCard(
			WebsiteUi::url($eWebsite['eWebsiteDomain'], internalDomain: TRUE).'?customize=1',
			$title,
			$this->getDesignStamp($eWebsite),
			$text,
			[
				$eWebsite['customBackground'],
				$eWebsite['customColor'],
				$eWebsite['customLinkColor'] ?? $eWebsite['customBackground']
			]
		);

	}

	// Le cachet resserré de l'offre qui enregistre l'apparence, au bout de la carte et de l'entrée de la roue, quand la structure ne la tient pas. Le titre de la carte espace ses enfants ; l'entrée de menu, du texte courant, détache le cachet du libellé par la marge d'usage.
	protected function getDesignStamp(Website $eWebsite, bool $menu = FALSE): string {

		if($eWebsite['hasDesignOffer']) {
			return '';
		}

		$stamp = implode('', \structure\StructureUi::getObserverEntries('getFeatureStampEntries', \structure\Structure::FEATURE_DESIGN, TRUE));

		return $menu ? '<span class="ml-1">'.$stamp.'</span>' : $stamp;

	}

	public function configure(Website $eWebsite, \Collection $cWebpage, \Collection $cMenu, \Collection $cNews): string {

		$h = '<div class="tabs tabs-h" id="website-configure" onrender="'.encode('Lime.Tab.restore(this, "pages", '.(get_exists('tab') ? '"'.GET('tab', ['pages', 'news'], 'pages').'"' : 'null').')').'">';

			$h .= '<div class="tabs-item">';
				$h .= \main\DesignUi::getTabItem('pages', s("Pages"), TRUE);
				$h .= \main\DesignUi::getTabItem('menu', s("Menu"));
				$h .= \main\DesignUi::getTabItem('news', s("Actualités"));
			$h .= '</div>';

			$h .= '<div class="tab-panel selected" data-tab="pages">';
				$h .= $this->getPages($eWebsite, $cWebpage);
			$h .= '</div>';

			$h .= '<div class="tab-panel" data-tab="menu">';
				$h .= $this->getMenu($eWebsite, $cWebpage, $cMenu);
			$h .= '</div>';

		$h .= '<div class="tab-panel" data-tab="news">';
			$h .= $this->getNews($eWebsite, $cNews);
		$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function getPages(Website $eWebsite, \Collection $cWebpage): string {

		if($cWebpage->empty()) {
			return '<div class="util-empty">'.s("Il n'y a aucune page à afficher.").'</div>';
		}

		$h = '<div class="mb-1">';
			$h .= '<a href="/website/webpage:create?structure='.$eWebsite['structure']['id'].'" class="btn btn-secondary">'.\Asset::icon('plus-circle').' '.s("Nouvelle page").'</a>';
		$h.= '</div>';

		$h .= '<div class="website-page-wrapper">';

		$h .= '<table class="tr-even website-page-table util-table-stack util-list-cards">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="website-page-url">'.s("Adresse").'</th>';
					$h .= '<th class="td-min-content">'.s("Bandeau").'</th>';
					$h .= '<th class="td-fill">'.s("Titre").'</th>';
					$h .= '<th class="website-page-content">'.s("Contenu").'</th>';
					$h .= '<th>'.s("Statut").'</th>';
					$h .= '<th></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($cWebpage as $eWebpage) {

				$h .= '<tr class="website-page-row util-table-stack-lead">';

					$h .= '<td class="website-page-url text-break">';
						$h .= '/'.encode($eWebpage['url']);
					$h .= '</td>';

					$h .= '<td class="td-min-content website-page-banner util-table-stack-lead-cell">';
						$h .= new \media\WebpageBannerUi()->getCamera($eWebpage, width: 'var(--website-page-banner)', height: 'calc(var(--website-page-banner) / 3)');
					$h .= '</td>';

					$h .= '<td class="util-list-subject website-page-title td-fill">';
						$h .= '<span class="util-text-ellipsis"><a href="'.WebsiteUi::url($eWebsite['eWebsiteDomain'], '/'.$eWebpage['url']).'">'.encode($eWebpage['title']).'</a></span>';
					$h .= '</td>';

					$h .= '<td class="website-page-content">';
						$h .= $this->getContent($eWebpage['content'], '/website/webpage:updateContent?structure='.$eWebpage['structure']['id'].'&id='.$eWebpage['id']);
					$h .= '</td>';

					$h .= '<td class="td-min-content website-page-status">';
						$h .= match($eWebpage['status']) {
							Webpage::ACTIVE => '<span class="color-success">'.\Asset::icon('check-lg').' '.s("En ligne").'</span>',
							Webpage::INACTIVE => '<span class="color-muted">'.\Asset::icon('pause-fill').' '.s("Hors ligne").'</span>',
						};
					$h .= '</td>';

					$h .= '<td class="text-end util-table-stack-action hide-sm-down">';
						$items = '<a href="/website/webpage:updateContent?structure='.$eWebpage['structure']['id'].'&id='.$eWebpage['id'].'" class="dropdown-item">'.s("Modifier le contenu").'</a>';
						$items .= '<a href="/website/webpage:update?structure='.$eWebpage['structure']['id'].'&id='.$eWebpage['id'].'" class="dropdown-item">'.s("Paramétrer la page").'</a>';
						if($eWebpage->acceptUpdateStatus()) {
							$items .= match($eWebpage['status']) {
								Webpage::INACTIVE => '<a data-ajax="/website/webpage:doUpdateStatus" post-structure="'.$eWebpage['structure']['id'].'" post-id="'.$eWebpage['id'].'" post-status="'.Webpage::ACTIVE.'" class="dropdown-item">'.s("Mettre en ligne la page").'</a>',
								Webpage::ACTIVE => '<a data-ajax="/website/webpage:doUpdateStatus" post-structure="'.$eWebpage['structure']['id'].'" post-id="'.$eWebpage['id'].'" post-status="'.Webpage::INACTIVE.'" class="dropdown-item" data-confirm="'.s("La page deviendra inaccessible au public, voulez-vous continuer ?").'">'.s("Mettre hors ligne la page").'</a>'
							};
						}
						if($eWebpage->assertDelete()) {
							$items .= '<div class="dropdown-divider"></div>';
							$items .= '<a data-ajax="/website/webpage:doDelete" post-structure="'.$eWebpage['structure']['id'].'" post-id="'.$eWebpage['id'].'" class="dropdown-item" data-confirm="'.s("La page ainsi que toutes les données qui s'y trouvent seront supprimées, êtes-vous sûr de vouloir continuer ?").'">'.s("Supprimer définitivement la page").'</a>';
						}

						$h .= \main\DesignUi::getGear($items, s("Page"));
					$h .= '</td>';

					$h .= \main\DesignUi::getListSwipe($this->getPageSwipe($eWebpage));

					$h .= $this->getOpen('/website/webpage:update?structure='.$eWebpage['structure']['id'].'&id='.$eWebpage['id'], 'chevron-right');

				$h .= '</tr>';

			}

		$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le geste que le glissé découvre sous la carte d'une page, au téléphone, où la roue part : son état. Paramétrer
	 * est ce que fait déjà le toucher du rang, et la suppression reste dans le panneau qu'il ouvre.
	 */
	protected function getPageSwipe(Webpage $eWebpage): string {

		if($eWebpage->acceptUpdateStatus() === FALSE) {
			return '';
		}

		$attributes = 'data-ajax="/website/webpage:doUpdateStatus" post-structure="'.$eWebpage['structure']['id'].'" post-id="'.$eWebpage['id'].'"';

		return match($eWebpage['status']) {
			Webpage::INACTIVE => \main\DesignUi::getListSwipeAction('toggle-on', s("Mettre en ligne"), 'success', $attributes.' post-status="'.Webpage::ACTIVE.'"'),
			Webpage::ACTIVE => \main\DesignUi::getListSwipeAction('toggle-off', s("Mettre hors ligne"), 'primary', $attributes.' post-status="'.Webpage::INACTIVE.'" data-confirm="'.s("La page deviendra inaccessible au public, voulez-vous continuer ?").'"')
		};

	}

	public function getMenu(Website $eWebsite, \Collection $cWebpage, \Collection $cMenu): string {

		if($cWebpage->empty()) {
			return '<div class="util-empty">'.s("Il n'y a aucune page à afficher.").'</div>';
		}

		$h = '';

		if(
			$cMenu->notEmpty() and
			$cMenu->count() < 5
		) {

			$h .= \main\DesignUi::getCallout('info', s("Faites glisser une entrée par sa poignée pour la déplacer, ou déposez-la sous une autre pour en faire un sous-menu."));

		}

		$h .= '<div id="website-menu-editor" class="website-menu-editor" data-structure="'.$eWebsite['structure']['id'].'" data-website="'.$eWebsite['id'].'" onrender="WebsiteManage.initMenuEditor()">';

			if($cMenu->empty()) {
				$h .= '<div class="util-empty">'.s("Votre menu est vide.").'</div>';
			}

			$h .= '<ul class="website-menu-editor-list">';

				foreach($cMenu as $eMenu) {

					$h .= '<li class="website-menu-editor-item" data-id="'.$eMenu['id'].'">';

						$h .= $this->getMenuEntry($eWebsite, $eMenu, $cWebpage);

						$h .= '<div class="util-deck-branch">';

							$h .= '<ul class="website-menu-editor-list website-menu-editor-children util-drag-zone" data-parent="'.$eMenu['id'].'" data-label="'.s("Déposer ici pour placer comme sous-menu de « {value} »", encode($eMenu['label'])).'">';

								foreach($eMenu['cMenuChild'] as $eMenuChild) {

									$h .= '<li class="website-menu-editor-item" data-id="'.$eMenuChild['id'].'">';
										$h .= $this->getMenuEntry($eWebsite, $eMenuChild, $cWebpage);
									$h .= '</li>';

								}

							$h .= '</ul>';

						$h .= '</div>';

					$h .= '</li>';

				}

			$h .= '</ul>';

			$h .= $this->getMenuAdd($eWebsite);

		$h .= '</div>';

		return $h;

	}

	protected function getMenuAdd(Website $eWebsite): string {

		$h = '<div class="website-menu-editor-add">';

			$h .= '<a data-dropdown="bottom-start" class="btn btn-lg btn-secondary dropdown-toggle">';
				$h .= s("Ajouter une entrée dans le menu");
			$h .= '</a>';

			$h .= $this->getMenuAddList($eWebsite);

		$h .= '</div>';

		return $h;

	}

	protected function getMenuAddChild(Website $eWebsite, Menu $eMenuParent): string {

		$h = '<div class="website-menu-editor-add-child">';

			$h .= '<a data-dropdown="bottom-end" class="btn btn-outline-primary dropdown-toggle">';
				$h .= \Asset::icon('plus').' '.s("Sous-menu");
			$h .= '</a>';

			$h .= $this->getMenuAddList($eWebsite, $eMenuParent);

		$h .= '</div>';

		return $h;

	}

	protected function getMenuAddList(Website $eWebsite, Menu $eMenuParent = new Menu()): string {

		$parent = $eMenuParent->empty() ? '' : '&parent='.$eMenuParent['id'];
		$url = '/website/menu:create?structure='.$eWebsite['structure']['id'];

		$h = '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title">';
				if($eMenuParent->notEmpty()) {
					$h .= s("Ajouter à ce sous-menu");
				} else {
					$h .= s("Ajouter au menu");
				}
			$h .= '</div>';
			$h .= '<a href="'.$url.'&for=webpage'.$parent.'" class="dropdown-item">'.s("Un lien une page de votre site").'</a>';
			$h .= '<a href="'.$url.'&for=url'.$parent.'" class="dropdown-item">'.s("Un lien un autre site internet").'</a>';
			$h .= '<a href="'.$url.'&for=label'.$parent.'" class="dropdown-item">'.s("Un texte sans lien").'</a>';
		$h .= '</div>';

		return $h;

	}

	protected function getMenuEntry(Website $eWebsite, Menu $eMenu, \Collection $cWebpage): string {

		$badge = '';
		$target = '';

		if($eMenu['webpage']->notEmpty()) {

			$eWebpage = $cWebpage->offsetExists($eMenu['webpage']['id']) ? $cWebpage[$eMenu['webpage']['id']] : $eMenu['webpage'];

			$target = '/'.encode($eWebpage['url']);

			if($eWebpage->offsetExists('status')) {

				$badge = match($eWebpage['status']) {
					Webpage::ACTIVE => '',
					Webpage::INACTIVE => ' <span class="badge badge-neutral">'.s("Page hors ligne").'</span>',
				};

			}

		} else if($eMenu['url'] !== NULL) {
			$target = \Asset::icon('box-arrow-up-right').' <a href="'.encode($eMenu['url']).'" target="_blank">'.encode($eMenu['url']).'</a>';
		}

		$h = '<div class="util-deck website-menu-editor-entry">';

			$eMenu->setQuickAttribute('structure', $eMenu['structure']['id']);

			$buttons = $this->getMenuAddChild($eWebsite, $eMenu);
			$buttons .= '<a data-ajax="/website/menu:doDelete" post-structure="'.$eMenu['structure']['id'].'" post-id="'.$eMenu['id'].'" class="btn btn-only-icon btn-outline-primary" data-confirm="'.s("L'entrée sera retirée du menu, avec son sous-menu s'il en a un. Voulez-vous continuer ?").'">'.\Asset::icon('trash').'</a>';

			$h .= \main\DesignUi::getDeckHeadVisual(
				\main\DesignUi::getDragHandle(),
				$eMenu->quick('label', encode($eMenu['label'])).$badge,
				more: ($target === '') ? '' : '<p class="website-menu-editor-target">'.$target.'</p>',
				aside: $buttons,
				asideAttributes: ['class' => 'website-menu-editor-buttons']
			);

		$h .= '</div>';

		return $h;

	}

	/**
	 * La taille du contenu, ou « Rédiger » quand il est vide, en lien vers sa rédaction. Au téléphone, le rang entier
	 * s'ouvre et couvre ce lien : un verbe n'y ferait rien, et le contenu vide s'y dit « Sans contenu ».
	 */
	protected function getContent(?string $content, string $url): string {

		if($content === NULL) {
			$h = '<a href="'.$url.'" class="hide-sm-down">'.s("Rédiger").'</a>';
			// Le second rendu de « Rédiger » : le CSS ne peut pas tirer un état d'un verbe.
			$h .= '<span class="hide-md-up">'.s("Sans contenu").'</span>';
			return $h;
		} else {
			return '<a href="'.$url.'" class="website-content-size">'.p("{value} mot", "{value} mots", Website::countWords($content)).'</a>';
		}

	}

	/**
	 * Le chevron ou le crayon d'un rang, que seul le téléphone montre : le rang y devient un rang touché entier, qui
	 * ouvre `$url`, et la roue part. La cellule est rendue à toutes les largeurs et masquée au bureau, parce que le CSS
	 * ne peut pas la tirer d'un lien voisin : au bureau, le titre d'une page mène à la page publique, et aucun lien de
	 * menu de la roue n'ouvre le rang entier.
	 */
	protected function getOpen(string $url, string $icon): string {

		$h = '<td class="td-min-content td-vertical-align-middle hide-md-up util-table-stack-action">';
			$h .= '<a href="'.$url.'" class="util-link-cover">'.\Asset::icon($icon).'</a>';
		$h .= '</td>';

		return $h;

	}

	public function getNews(Website $eWebsite, \Collection $cNews): string {

		$h = '<div class="text-end mb-1">';
			$h .= '<a href="/website/news:create?structure='.$eWebsite['structure']['id'].'" class="btn btn-secondary">'.\Asset::icon('plus-circle').' '.s("Nouvelle actualité").'</a>';
		$h.= '</div>';

		if($cNews->empty()) {
			$h .= '<div class="util-empty">'.s("Il n'y a aucune actualité à afficher pour le moment.").'</div>';
		} else {

			$h .= '<div class="website-news-wrapper">';

			$h .= '<table class="tr-even website-news-table util-table-stack util-list-cards">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Titre").'</th>';
						$h .= '<th class="website-page-content">'.s("Contenu").'</th>';
						$h .= '<th>'.s("Date de publication").'</th>';
						$h .= '<th>'.s("Statut").'</th>';
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';
					foreach($cNews as $eNews) {

						$eNews->setQuickAttribute('structure', $eNews['structure']['id']);

						$h .= '<tr>';

							$h .= '<td class="util-list-subject">';
								$h .= $eNews->quick('title', encode($eNews['title']));
							$h .= '</td>';

							$h .= '<td class="website-page-content">';
								$h .= $this->getContent($eNews['content'], '/website/news:update?structure='.$eNews['structure']['id'].'&id='.$eNews['id']);
							$h .= '</td>';

							$h .= '<td>';
								$h .= '<span class="util-table-stack-mark">'.$eNews->quick('publishedAt', \util\DateUi::numeric($eNews['publishedAt'], \util\DateUi::DATE_HOUR_MINUTE)).'</span>';
								if($eNews['isPublished'] === FALSE) {
									$h .= ' '.\Asset::icon('watch');
								}
							$h .= '</td>';

							$h .= '<td>';
								$h .= match($eNews['status']) {
									News::READY => '<span class="color-success">'.\Asset::icon('check-lg').' '.s("Prête").'</span>',
									News::DRAFT => '<span class="color-muted">'.\Asset::icon('pencil-fill').' '.s("Brouillon").'</span>',
								};
							$h .= '</td>';

							$h .= '<td class="text-end util-table-stack-action hide-sm-down">';
								$items = '<a href="/website/news:update?structure='.$eNews['structure']['id'].'&id='.$eNews['id'].'" class="dropdown-item">'.s("Modifier").'</a>';
								$items .= match($eNews['status']) {
									News::DRAFT => '<a data-ajax="/website/news:doUpdateStatus" post-structure="'.$eNews['structure']['id'].'" post-id="'.$eNews['id'].'" post-status="'.News::READY.'" class="dropdown-item">'.s("Passer de brouillon à prête").'</a>',
									News::READY => '<a data-ajax="/website/news:doUpdateStatus" post-structure="'.$eNews['structure']['id'].'" post-id="'.$eNews['id'].'" post-status="'.News::DRAFT.'" class="dropdown-item" data-confirm="'.s("L'actualité deviendra inaccessible au public, voulez-vous continuer ?").'">'.s("Revenir en brouillon").'</a>'
								};
								$items .= '<div class="dropdown-divider"></div>';
								$items .= '<a data-ajax="/website/news:doDelete" post-structure="'.$eNews['structure']['id'].'" post-id="'.$eNews['id'].'" class="dropdown-item" data-confirm="'.s("L'actualité sera supprimée, êtes-vous sûr de vouloir continuer ?").'">'.s("Supprimer définitivement").'</a>';

								$h .= \main\DesignUi::getGear($items, s("Actualité"));
							$h .= '</td>';

							$h .= $this->getOpen('/website/news:update?structure='.$eNews['structure']['id'].'&id='.$eNews['id'], 'pencil');

						$h .= '</tr>';

					}
				$h .= '</tbody>';
			$h .= '</table>';

			$h .= '</div>';

		}

		return $h;

	}

}
?>
