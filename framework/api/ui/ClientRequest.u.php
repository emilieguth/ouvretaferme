<?php
namespace api;

class ClientRequestUi {

	/* Les formations sont le domaine le moins demandé par une application : il attend un clic, les autres se lisent dépliés. */
	const DOMAINS_FOLDED = ['learning'];

	private static function getHero(): string {

		return \main\DesignUi::getPageHero(
			s("Demander un accès à l'API pour votre application"),
			icon: 'plug-fill',
			lead: s("Les applications connectées par API doivent être validées par l'équipe de Ouvretaferme."),
			actions: '<div class="flex-buttons mt-2"><a href="https://ouvretaferme.gitbook.io/ouvretaferme" class="btn btn-outline-primary">'.\Asset::icon('book').' '.s("Documentation de l'API").'</a></div>'
		);

	}

	/**
	 * La connexion et l'inscription ramènent toutes deux au formulaire.
	 */
	public function getVisitor(): string {

		$h = self::getHero();

		$content = '<div class="util-block-info mb-2">'.s("Utilisez votre compte Ouvretaferme pour demander un accès à l'API.").'</div>';
		$content .= new \user\UserUi()->logInBasic(withSignUp: TRUE, redirect: \Lime::getUrl().'/api/demande');

		$h .= \main\DesignUi::getBand($content);

		return $h;

	}

	/**
	 * La porte de la facturation électronique (`connector/pdp/ui/Pdp.u.php`) : les réponses de l'équipe sont signalées à l'adresse du compte.
	 */
	public function getUnverified(\user\User $eUser): string {

		$start = '<p>'.s("Vérifiez votre adresse e-mail pour accéder à cette fonctionnalité.").'</p>';
		$start .= '<p>'.s("Vous avez indiqué l'adresse e-mail {value} pour vous connecter sur {siteName}.", '<b>'.encode($eUser['email']).'</b>').'</p>';

		$buttons = '<a data-ajax="/user/verify:doSend" class="btn btn-primary">'.s("Vérifier mon adresse e-mail maintenant").'</a>';
		$buttons .= '<a href="/user/settings:updateEmail" class="btn btn-outline-primary">'.s("Modifier mon e-mail").'</a>';

		$h = self::getHero();
		$h .= \main\DesignUi::getBand(\main\DesignUi::getStartPoster(
			title: s("Votre adresse e-mail"),
			content: $start,
			buttons: $buttons,
			friend: 'enveloppe'
		));

		return $h;

	}

	/**
	 * Le formulaire, et sa colonne qui recompte les droits cochés. Les raisons et les lignes de la colonne
	 * sont toutes écrites, cachées, et `ApiRequest` montre celles des usages cochés : le JS ne porte aucun texte.
	 *
	 * @param array<string, array<string, string[]>> $usagesByDomain
	 */
	public function create(ClientRequest $e, array $usagesByDomain): string {

		$e->expects(['user' => ['firstName', 'lastName', 'email']]);

		\Asset::js('api', 'request.js');

		$form = new \util\FormUi();

		$h = self::getHero();

		$content = $form->openAjax('/api/request:doCreate', ['id' => 'api-request-create', 'class' => 'util-layout-aside']);

			$content .= '<div>';
				$content .= '<div class="util-cards util-cards-1 mb-2">';

					$content .= $this->getCard(s("L'application"), $form->dynamicGroups($e, ['organization', 'appName*', 'description*', 'website*', 'privacyUrl*', 'redirectUris*']));
					$content .= $this->getCard(s("Droits demandés"), $this->getScopes($form, $usagesByDomain));
					$content .= '<div class="hide" data-api-request-reasons>'.$this->getCard(s("Pourquoi ces droits"), $this->getReasons($form, $usagesByDomain)).'</div>';

				$content .= '</div>';
			$content .= '</div>';

			$content .= '<div class="util-layout-aside-side">';
				$content .= '<div class="util-card">';
					$content .= \main\DesignUi::getTitle('h3', s("Votre demande"));
					$cells = '<span>'.s("Envoyée par").'</span><span>'.\user\UserUi::name($e['user']).'<div class="util-annotation">'.encode($e['user']['email']).'</div></span>';
					$content .= \main\DesignUi::getRows(\main\DesignUi::getRow('div', $cells), class: 'mt-0');
					$content .= '<h4 class="mt-1">'.s("Droits demandés").'</h4>';
					$content .= $this->getSummary($usagesByDomain);
					$content .= '<div class="mt-1">'.$form->submit(s("Envoyer la demande")).'</div>';
				$content .= '</div>';
			$content .= '</div>';

		$content .= $form->close();

		$h .= \main\DesignUi::getBand($content);

		return $h;

	}

	private function getCard(string $title, string $content): string {

		$h = '<div class="util-card">';
			$h .= \main\DesignUi::getTitle('h3', $title);
			$h .= $content;
		$h .= '</div>';

		return $h;

	}

	private function getFoldHead(string $title): string {

		return \main\DesignUi::getFoldHead($title, class: 'mb-0', tag: 'a');

	}

	/**
	 * Les cases du tableau « Détail des accès » de l'admin, un pli par domaine. Sous chaque usage, la phrase de
	 * consentement de sa lecture : celle que les structures liront, sans le nom de l'application qui n'est pas
	 * encore choisi.
	 */
	private function getScopes(\util\FormUi $form, array $usagesByDomain, array $reasons = []): string {

		$oauth = new OauthUi();

		// Avec les raisons, ce sont les droits que l'équipe accorde : ceux de la demande, tous cochés, chacun sous la
		// raison que le demandeur a donnée, et qui deviennent les droits du client.
		$granted = ($reasons !== []);
		$name = $granted ? 'cScope' : 'cClientRequestScope';

		$h = '';

		if($granted === FALSE) {
			$h .= '<div class="util-block-info mb-1">'.s("Demandez seulement ce dont l'application a besoin, avec une raison pour chaque droit.").'</div>';
		}

		$h .= '<div '.attr('data-wrapper', $name).'>';

			foreach($usagesByDomain as $domain => $usages) {

				[$domainLabel, $domainIcon] = $oauth->getDomainLabel($domain);

				$fold = '<table class="table-unstyled tr-bordered">';

					$fold .= '<thead>';
						$fold .= '<tr>';
							$fold .= '<th>'.s("Droit").'</th>';
							$fold .= '<th class="text-center td-min-content">'.s("Lecture").'</th>';
							$fold .= '<th class="text-center td-min-content">'.s("Écriture").'</th>';
						$fold .= '</tr>';
					$fold .= '</thead>';

					$fold .= '<tbody>';

						foreach($usages as $usage => $rights) {

							[$label, ] = $oauth->getDomainLabel($usage);

							$fold .= '<tr>';
								$fold .= '<td>';
									$fold .= '<div><b>'.$label.'</b></div>';
									if($granted) {
										$fold .= '<div class="util-annotation">'.\Asset::icon('chat-quote').' '.encode($reasons[$usage]).'</div>';
									} else {
										$fold .= '<div class="util-annotation">'.$oauth->getConsequence($usage.':read', '').'</div>';
									}
								$fold .= '</td>';

								foreach(['read', 'write'] as $right) {

									$fold .= '<td class="text-center td-min-content td-vertical-align-middle">';

										if(in_array($right, $rights, TRUE)) {
											$fold .= \main\DesignUi::getCheckbox('label', $form->inputCheckbox($name.'[]', $usage.':'.$right, [
												'data-usage' => $usage,
												'data-right' => $right,
												'checked' => $granted,
											]));
										}

									$fold .= '</td>';

								}

							$fold .= '</tr>';

						}

					$fold .= '</tbody>';

				$fold .= '</table>';

				$h .= \main\DesignUi::getFold($this->getFoldHead('<div class="util-subtitle">'.\Asset::icon($domainIcon).' '.$domainLabel.'</div>'), $fold, in_array($domain, self::DOMAINS_FOLDED, TRUE) === FALSE);

			}

		$h .= '</div>';

		return $h;

	}

	private function getReasons(\util\FormUi $form, array $usagesByDomain): string {

		$oauth = new OauthUi();

		$h = '';

		foreach($usagesByDomain as $usages) {

			foreach(array_keys($usages) as $usage) {

				[$label, $icon] = $oauth->getDomainLabel($usage);

				$h .= $form->group(
					\Asset::icon($icon).' <b>'.$label.'</b>'.\util\FormUi::asterisk(),
					$form->text('reason['.$usage.']'),
					['data-wrapper' => 'reason['.$usage.']', 'class' => 'hide', 'data-api-request-reason' => $usage]
				);

			}

		}

		return $h;

	}

	private function getSummary(array $usagesByDomain): string {

		$oauth = new OauthUi();

		$h = '<p class="util-helper" data-api-request-empty>'.s("Aucun droit coché").'</p>';

		// Un pli par domaine comme sur la page des demandes, montré dès qu'un de ses usages est coché
		foreach($usagesByDomain as $domain => $usages) {

			[$domainLabel, $domainIcon] = $oauth->getDomainLabel($domain);

			$fold = '';

			foreach($usages as $usage => $rights) {

				foreach($rights as $right) {
					$cells = '<span>'.$oauth->getDomainLabel($usage)[0].'</span>';
					$cells .= '<span>'.$oauth->getRightLabel($usage, $right).'</span>';
					$fold .= \main\DesignUi::getRow('div', $cells, 'hide', ['data-api-request-summary' => $usage.':'.$right]);
				}

			}

			$h .= \main\DesignUi::getFold($this->getFoldHead('<div class="util-subtitle">'.\Asset::icon($domainIcon).' '.$domainLabel.'</div>'), $fold, TRUE, 'hide', ['data-api-request-domain'], 'util-rows mt-0 mb-1');

		}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'entrée du coin des développeurs de Mon compte, comme les coins voisins.
	 *
	 * @param array<string, int> $counts
	 */
	public function getAccountEntry(array $counts, int $unread): string {

		$states = [];

		foreach([ClientRequest::WAITING, ClientRequest::ACCEPTED, ClientRequest::REFUSED] as $status) {

			if(isset($counts[$status])) {
				$states[] = match($status) {
					ClientRequest::WAITING => p("{value} en attente", "{value} en attente", $counts[$status]),
					ClientRequest::ACCEPTED => p("{value} accordée", "{value} accordées", $counts[$status]),
					ClientRequest::REFUSED => p("{value} refusée", "{value} refusées", $counts[$status]),
				};
			}

		}

		$h = '<h3>'.s("Coin des développeurs").'</h3>';
		$h .= \main\DesignUi::getCallout('info', s("Si vous souhaitez développer une application externe et la mettre à la disposition d'autres structures, vous avez besoin d'autorisations de la part de Ouvretaferme."));

		$tile = \Asset::icon('card-list');
		$tile .= '<div>'.s("Toutes mes demandes").'</div>';
		$tile .= '<span>';
			$tile .= implode(', ', $states);

			if($unread > 0) {
				$tile .= '<br/><b>'.p("{value} réponse non lue", "{value} réponses non lues", $unread).'</b>';
			}

		$tile .= '</span>';

		$tiles = \main\DesignUi::getTileLink('a', $tile, attributes: ['href' => '/api/demandes']);
		$tiles .= $this->getNewRequest();

		$h .= \main\DesignUi::getTiles($tiles, ['touch', 'touch-equal', 'touch-large'], 'mb-2');

		return $h;

	}

	private function getNewRequest(): string {

		$h = \Asset::icon('plug-fill');
		$h .= '<div>'.s("Demander des accès").'</div>';
		$h .= '<span>'.s("Pour une autre application").'</span>';

		return \main\DesignUi::getTileLink('a', $h, attributes: ['href' => '/api/demande']);

	}

	public static function getListHeader(): string {

		return \main\DesignUi::getPageHeader(
			s("Mes demandes d'accès"),
			back: \user\UserSetting::$accountOpen ? '/main/account' : '',
			backLabel: \user\UserSetting::$accountOpen ? s("Mon compte") : '',
			create: '<a href="/api/demande" class="btn btn-primary">'.\Asset::icon('plus-circle').' '.s("Demander des accès").'</a>'
		);

	}

	/**
	 * Un onglet par application, du plus récent au plus ancien, qui porte seul le nombre des messages non lus.
	 * Une seule demande n'a pas d'onglet : le nom de l'application est le titre de la page et porte l'état.
	 */
	public function getList(\Collection $cClientRequest, ClientRequest $eClientRequestSelected): string {

		if($cClientRequest->empty()) {
			return '<p class="util-empty">'.s("Vous n'avez encore fait aucune demande d'accès à l'API.").'</p>';
		}

		if($cClientRequest->count() === 1) {

			$eClientRequest = $cClientRequest->first();

			$h = \main\DesignUi::getTitle('h3', encode($eClientRequest['appName']).' '.self::getStatusBadge($eClientRequest));
			$h .= $this->getRequest($eClientRequest, TRUE);

			return $h;

		}

		// Un onglet est un lien et non un panneau caché : la page date la lecture du fil qu'elle affiche, donc seul
		// le serveur sait lequel est ouvert.
		$h = '<div class="tabs tabs-h tabs-h-fold">';

			$h .= '<div class="tabs-item">';
				foreach($cClientRequest as $eClientRequest) {
					$unread = ($eClientRequest['unread'] > 0) ? ' '.\main\DesignUi::getCounter($eClientRequest['unread']) : '';
					$h .= '<a class="tab-item'.($eClientRequest->is($eClientRequestSelected) ? ' selected' : '').'" '.attr('data-tab', $eClientRequest['id']).' href="'.self::url($eClientRequest).'">'.encode($eClientRequest['appName']).$unread.'</a>';
				}
			$h .= '</div>';

			$h .= '<div class="tab-panel selected" '.attr('data-tab', $eClientRequestSelected['id']).'>';
				$h .= $this->getRequest($eClientRequestSelected, FALSE);
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La demande, puis ses échanges. Sous le nom de l'application, les échanges passent d'un rang.
	 */
	private function getRequest(ClientRequest $eClientRequest, bool $single): string {

		$heading = $single ? 'h4' : 'h3';

		$h = $this->getRecord($eClientRequest, $single === FALSE, FALSE);
		$h .= $this->getRightsSection($eClientRequest['rightsByDomain'], [], $heading);

		// L'onglet porte le non-lu : le titre du fil ne le compte que sans onglet.
		$h .= new ClientRequestMessageUi()->getThread($eClientRequest, $eClientRequest['cClientRequestMessage'], $single ? $eClientRequest['unread'] : 0, ClientRequestMessage::REQUESTER, $heading);

		return $h;

	}

	/**
	 * La fiche à pastilles de la demande, une ligne par caractéristique, sur le modèle de celle d'un justificatif.
	 * L'équipe y lit en plus qui demande.
	 */
	private function getRecord(ClientRequest $eClientRequest, bool $withStatus, bool $forTeam): string {

		$link = fn(string $url): string => '<a href="'.encode($url).'" target="_blank" rel="noopener">'.encode($url).'</a>';

		$h = '';

		if($withStatus) {
			$h .= \main\DesignUi::getRecordItem(s("État"), self::getStatusBadge($eClientRequest));
		}

		if($forTeam) {

			$requester = \user\UserUi::name($eClientRequest['user']);

			if($eClientRequest['organization'] !== NULL) {
				$requester .= ', '.encode($eClientRequest['organization']);
			}

			$h .= \main\DesignUi::getRecordItem(s("Demandée par"), $requester.'<div class="util-annotation">'.encode($eClientRequest['user']['email']).'</div>');

		}

		$h .= \main\DesignUi::getRecordItem(s("Déposée le"), \util\DateUi::numeric($eClientRequest['createdAt'], \util\DateUi::DATE));

		if($forTeam and $eClientRequest['statusAt'] !== NULL) {
			$h .= \main\DesignUi::getRecordItem(s("Décidée le"), \util\DateUi::numeric($eClientRequest['statusAt'], \util\DateUi::DATE));
		}

		if($forTeam and $eClientRequest['client']->notEmpty()) {

			$application = '<a href="'.self::urlClient($eClientRequest['client']).'">'.encode($eClientRequest['client']['name']).'</a>';

			if($eClientRequest['client']['status'] === Client::DISABLED) {
				$application .= ' '.ClientUi::getDisabledBadge();
			}

			$h .= \main\DesignUi::getRecordItem(s("Application"), $application);

		}

		if($eClientRequest['client']->notEmpty()) {
			$h .= \main\DesignUi::getRecordItem(s("client_id"), $this->getClientIdForCopy($eClientRequest), class: 'util-record-item-wide');
		}

		$h .= \main\DesignUi::getRecordItem(s("Description"), \util\TextUi::multiline($eClientRequest['description']), class: 'util-record-item-wide');
		$h .= \main\DesignUi::getRecordItem(s("Site web"), $link($eClientRequest['website']));
		$h .= \main\DesignUi::getRecordItem(s("Confidentialité"), $link($eClientRequest['privacyUrl']));
		$h .= \main\DesignUi::getRecordItem(s("Adresses de retour"), $this->getRedirectUris($eClientRequest, $forTeam), class: 'util-record-item-wide');

		return \main\DesignUi::getRecord('<ul class="util-record-list">'.$h.'</ul>');

	}

	/**
	 * L'équipe lit sous chaque adresse qui n'est pas sur le domaine du site que l'écart est à vérifier : un hébergeur
	 * peut le justifier, une adresse d'autrui non.
	 */
	private function getRedirectUris(ClientRequest $eClientRequest, bool $forTeam): string {

		// L'écart ne se signale qu'à l'équipe et tant qu'il reste à décider : une fois la demande décidée, il ne demande plus rien.
		$redirectUrisForeign = ($forTeam and $eClientRequest['status'] === ClientRequest::WAITING) ? $eClientRequest['redirectUrisForeign'] : [];

		// Une adresse par bloc, l'alerte sous la sienne. L'enveloppe porte la mise en ligne que la fiche dense donne
		// aux enfants directs d'une valeur, ce qui laisse chaque adresse sur sa ligne.
		$h = '<div>';

		foreach($eClientRequest['redirectUris'] as $redirectUri) {

			$h .= '<div>';
				$h .= encode($redirectUri);

				if(in_array($redirectUri, $redirectUrisForeign, TRUE)) {
					$h .= '<div class="util-annotation color-warning">'.\Asset::icon('exclamation-triangle').' '.s("Pas sur le domaine du site web, {host}", ['host' => encode($eClientRequest['siteHost'])]).'</div>';
				}

			$h .= '</div>';

		}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La valeur dans son addon et le bouton qui la copie, comme une adresse de facturation électronique.
	 */
	private function getClientIdForCopy(ClientRequest $eClientRequest): string {

		$form = new \util\FormUi();
		$id = 'api-request-client-'.$eClientRequest['id'];

		return $form->inputGroup(
			$form->addon(encode($eClientRequest['client']['clientId']), ['id' => $id]).
			' '.\util\TextUi::copy('#'.$id, s("Identifiant copié"), s("Copier"), 'btn btn-outline-primary')
		);

	}

	/**
	 * Les droits en section à part, sous la fiche : la fiche dense pose ses valeurs en ligne, où les plis
	 * se suivraient sur une même rangée et s'y déplaceraient à chaque ouverture.
	 *
	 * @param array<string, array{usages: array<string, string>, writes: int, open: bool}> $rightsByDomain
	 * @param array<string, string> $reasons
	 */
	private function getRightsSection(array $rightsByDomain, array $reasons, string $heading): string {

		$h = \main\DesignUi::getTitle($heading, s("Droits"), class: 'mt-2');
		$h .= $this->getRights($rightsByDomain, $reasons);

		return $h;

	}

	/**
	 * Un pli par domaine, déplié quand il est court, dont la tête dit ce qu'il contient. Les raisons, quand on les passe, sont celles de tous les usages affichés : chacune s'écrit sous le sien.
	 *
	 * @param array<string, array{usages: array<string, string>, writes: int, open: bool}> $rightsByDomain
	 * @param array<string, string> $reasons
	 */
	private function getRights(array $rightsByDomain, array $reasons): string {

		$oauth = new OauthUi();

		$h = '';

		foreach($rightsByDomain as $domain => $rights) {

			[$label, $icon] = $oauth->getDomainLabel($domain);

			$usages = count($rights['usages']);

			// Le niveau « write » se lit « Lecture et écriture » (`OauthUi::getRightLabel()`) : la tête compte ceux qui écrivent
			if($rights['writes'] === 0) {
				$summary = p("{value} usage, en lecture", "{value} usages, en lecture", $usages);
			} else if($rights['writes'] === $usages) {
				$summary = p("{value} usage, en lecture et en écriture", "{value} usages, en lecture et en écriture", $usages);
			} else {
				$summary = p("{value} usage", "{value} usages", $usages).', '.p("dont {value} en écriture", "dont {value} en écriture", $rights['writes']);
			}

			$fold = '';

			foreach($rights['usages'] as $usage => $right) {
				$cells = '<div>';
					$cells .= $oauth->getDomainLabel($usage)[0];
					if($reasons !== []) {
						$cells .= '<div class="util-annotation">'.encode($reasons[$usage]).'</div>';
					}
				$cells .= '</div>';
				$cells .= '<span>'.$oauth->getRightLabel($usage, $right).'</span>';
				$fold .= \main\DesignUi::getRow('div', $cells);
			}

			$h .= \main\DesignUi::getFold($this->getFoldHead('<div class="util-subtitle">'.\Asset::icon($icon).' '.$label.' <span class="util-annotation">'.$summary.'</span></div>'), $fold, $rights['open'], contentClass: 'util-rows mt-0 mb-1');

		}

		return $h;

	}

	public static function getStatusLabel(ClientRequest $eClientRequest): string {

		return match($eClientRequest['status']) {
			ClientRequest::WAITING => s("En attente"),
			ClientRequest::ACCEPTED => s("Accordée"),
			ClientRequest::REFUSED => s("Refusée"),
		};

	}

	public static function url(ClientRequest $eClientRequest): string {
		return '/api/demandes?request='.$eClientRequest['id'];
	}

	public static function urlClient(Client $eClient): string {
		return '/api/admin/:update?id='.$eClient['id'];
	}

	public static function getStatusBadge(ClientRequest $eClientRequest): string {

		$class = match($eClientRequest['status']) {
			ClientRequest::WAITING => 'badge-info',
			ClientRequest::ACCEPTED => 'badge-success',
			ClientRequest::REFUSED => 'badge-danger',
		};

		return '<span class="badge '.$class.' badge-dot">'.self::getStatusLabel($eClientRequest).'</span>';

	}

	/**
	 * Les demandes, dans leur onglet de l'administration : celles qui attendent l'équipe, puis celles qu'elle a
	 * décidées, les refusées seulement quand l'interrupteur les demande. L'interrupteur est un lien : l'adresse
	 * garde son état.
	 */
	public function getForAdmin(\Collection $cClientRequest, bool $withRefused): string {

		\Asset::css('api', 'admin.css');

		$cClientRequestWaiting = $cClientRequest->find(fn(ClientRequest $eClientRequest) => $eClientRequest['status'] === ClientRequest::WAITING);
		$cClientRequestDecided = $cClientRequest->find(fn(ClientRequest $eClientRequest) => $eClientRequest['status'] !== ClientRequest::WAITING);

		$h = \main\DesignUi::getTitle('h3', s("À décider"));

		if($cClientRequestWaiting->empty()) {
			$h .= '<div class="util-empty">'.s("Aucune demande n'attend de décision.").'</div>';
		} else {
			$h .= $this->getTable($cClientRequestWaiting);
		}

		$h .= \main\DesignUi::getTitle('h3', s("Décidées"), '<div>'.\util\TextUi::switch(['href' => '/api/admin/?tab=requests'.($withRefused ? '' : '&refused=1')], $withRefused, s("Demandes refusées"), s("Demandes refusées")).'</div>', 'mt-2');

		if($cClientRequestDecided->empty()) {
			$h .= '<div class="util-empty">'.s("Aucune demande n'a encore été décidée.").'</div>';
		} else {
			$h .= $this->getTable($cClientRequestDecided);
		}

		return $h;

	}

	/**
	 * Une demande que l'équipe n'a pas lue se lit en gras. Une demande accordée mène à son application.
	 */
	private function getTable(\Collection $cClientRequest): string {

		$h = '<div class="util-table util-table-even util-table-stack api-requests">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Application").'</div>';
				$h .= '<div>'.s("Demandée par").'</div>';
				$h .= '<div class="text-center">'.s("Déposée le").'</div>';
				$h .= '<div>'.s("Dernier échange").'</div>';
				$h .= '<div class="text-center">'.s("État").'</div>';
			$h .= '</div>';

			foreach($cClientRequest as $eClientRequest) {

				$strong = fn(string $value): string => $eClientRequest['teamUnread'] ? '<b>'.$value.'</b>' : $value;

				$last = match($eClientRequest['lastSide']) {
					NULL => '',
					ClientRequestMessage::REQUESTER => s("Réponse du demandeur, {date}", ['date' => \util\DateUi::numeric($eClientRequest['lastAt'], \util\DateUi::DAY_MONTH)]),
					ClientRequestMessage::TEAM => s("Message de l'équipe, {date}", ['date' => \util\DateUi::numeric($eClientRequest['lastAt'], \util\DateUi::DAY_MONTH)]),
				};

				$h .= '<div class="util-table-row">';
					$h .= '<div><a href="/api/admin/request/'.$eClientRequest['id'].'">'.$strong(encode($eClientRequest['appName'])).'</a></div>';
					$h .= '<div data-label="'.s("Demandée par").'">';
						$h .= $strong(\user\UserUi::name($eClientRequest['user']));
						if($eClientRequest['organization'] !== NULL) {
							$h .= '<div class="util-annotation">'.encode($eClientRequest['organization']).'</div>';
						}
					$h .= '</div>';
					$h .= '<div class="text-center" data-label="'.s("Déposée le").'">'.$strong(\util\DateUi::numeric($eClientRequest['createdAt'], \util\DateUi::DATE_HOUR_MINUTE)).'</div>';
					$h .= '<div data-label="'.s("Dernier échange").'">'.($last === '' ? '' : $strong($last)).'</div>';
					$h .= '<div class="text-center util-table-stack-action">';
						$h .= self::getStatusBadge($eClientRequest);
						if($eClientRequest['client']->notEmpty()) {
							$h .= '<div class="util-annotation"><a href="'.self::urlClient($eClientRequest['client']).'">'.s("Voir l'application").'</a></div>';
						}
					$h .= '</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	public static function getAdminHeader(ClientRequest $eClientRequest): string {

		return \main\DesignUi::getPageHeader(
			encode($eClientRequest['appName']),
			state: self::getStatusBadge($eClientRequest),
			back: '/api/admin/?tab=requests',
			backLabel: s("Demandes d'accès"),
			create: $eClientRequest->acceptDecide() ? '<a href="/api/admin/request:decide?id='.$eClientRequest['id'].'" class="btn btn-primary">'.\Asset::icon('check2-square').' '.s("Décider").'</a>' : ''
		);

	}

	/**
	 * La demande telle que l'équipe la relit, sur la fiche du demandeur : l'état est dans l'en-tête de la page.
	 */
	public function getAdmin(ClientRequest $eClientRequest): string {

		$eClientRequest->expects(['user', 'rightsByDomain', 'reasons', 'redirectUrisForeign', 'siteHost']);

		return $this->getRecord($eClientRequest, FALSE, TRUE).$this->getRightsSection($eClientRequest['rightsByDomain'], $eClientRequest['reasons'], 'h3');

	}

	/**
	 * Le panneau de la décision : accorder ou refuser, et un message au demandeur, qui est le motif d'un refus. Les
	 * deux décisions sont écrites, et `ApiClient.toggleDecision()` montre celle qui est choisie. Les lignes de la
	 * pesée qui dépendent des cases sont toutes écrites aussi, cachées : le JS ne porte aucun texte.
	 */
	public function decide(ClientRequest $e): \Panel {

		$e->expects(['id', 'appName', 'user', 'organization', 'website', 'usagesRequested', 'reasons', 'redirectUrisForeign', 'siteHost', 'cClientPrevious']);

		\Asset::js('api', 'admin.js');

		$form = new \util\FormUi();

		$requester = \user\UserUi::name($e['user']);

		$h = $form->openAjax('/api/admin/request:doDecide?id='.$e['id'], ['class' => 'api-request-decide']);

			$h .= $form->group(
				s("Votre décision"),
				$form->radios('decision', [
					'accept' => s("Accorder"),
					'refuse' => s("Refuser"),
				], 'accept', ['columns' => 2, 'required' => TRUE]),
				['data-wrapper' => 'decision']
			);

			$h .= '<div data-decision="accept">';

				$h .= $form->group(s("Droits accordés"), $this->getScopes($form, $e['usagesRequested'], $e['reasons']));

				if($e['cClientPrevious']->notEmpty()) {

					$values = [];

					foreach($e['cClientPrevious'] as $eClient) {
						$values[$eClient['id']] = s("{app}, accordée le {date}", ['app' => encode($eClient['name']), 'date' => \util\DateUi::numeric($eClient['createdAt'], \util\DateUi::DATE)]);
					}

					$h .= $form->group(
						s("Application remplacée"),
						$form->radios('clientPrevious', $values, NULL, ['placeholder' => s("Aucune")]),
						['data-wrapper' => 'clientPrevious']
					);

				}

			$h .= '</div>';

			$h .= $form->group(
				'<span data-decision="accept">'.s("Votre message au demandeur").'</span><span data-decision="refuse" class="hide">'.s("Motif du refus").\util\FormUi::asterisk().'</span>',
				$form->textarea('content', NULL, ['rows' => 3]),
				['data-wrapper' => 'content']
			);

			$h .= '<div data-decision="accept">';
				$h .= $form->group(content: $this->getWeighAccept($e, $requester));
				$h .= $form->group(content: $form->submit(s("Accorder l'accès")));
			$h .= '</div>';

			$h .= '<div data-decision="refuse" class="hide">';
				$h .= $form->group(content: \main\DesignUi::getWeigh(
					'info',
					'x-circle',
					NULL,
					NULL,
					[
						['icon' => 'envelope', 'text' => s("{user} reçoit un e-mail avec votre motif.", ['user' => '<b>'.$requester.'</b>'])],
						['icon' => 'chat-left-text', 'text' => s("Votre motif entre dans les échanges de la demande, qui se ferment.")],
					],
					[s("Le demandeur peut faire une nouvelle demande.")],
					NULL
				));
				$h .= $form->group(content: $form->submit(s("Refuser l'accès")));
			$h .= '</div>';

		$h .= $form->close();

		$subTitle = $requester;

		if($e['organization'] !== NULL) {
			$subTitle .= ', '.encode($e['organization']);
		}

		return new \Panel(
			id: 'panel-api-request-decide',
			title: s("Décider de la demande"),
			subTitle: $subTitle,
			body: $h
		);

	}

	/**
	 * Une ligne par droit que l'équipe retire, et par application qu'elle remplace, montrée par `ApiClient.toggleDecision()`
	 * selon les cases et le choix.
	 */
	private function getWeighAccept(ClientRequest $e, string $requester): string {

		$oauth = new OauthUi();

		$consequences = [
			['icon' => 'key', 'text' => s("L'application est créée avec son client_id, son nom et ses adresses de retour, et les droits cochés.")],
		];

		foreach($e['usagesRequested'] as $usages) {

			foreach($usages as $usage => $rights) {

				$label = '<b>'.$oauth->getDomainLabel($usage)[0].'</b>';

				if(in_array('write', $rights, TRUE)) {
					$consequences[] = ['icon' => 'dash-circle', 'alert' => TRUE, 'attributes' => ['class' => 'hide', 'data-lost' => $usage.':write'], 'text' => s("L'écriture n'est pas accordée sur {usage}, l'application garde la lecture.", ['usage' => $label])];
				}

				$consequences[] = ['icon' => 'dash-circle', 'alert' => TRUE, 'attributes' => ['class' => 'hide', 'data-lost' => $usage.':read'], 'text' => s("Aucun droit n'est accordé sur {usage}.", ['usage' => $label])];

			}

		}

		if($e['redirectUrisForeign'] !== []) {

			$hosts = array_values(array_unique(array_map(fn(string $redirectUri) => parse_url($redirectUri, PHP_URL_HOST), $e['redirectUrisForeign'])));

			$consequences[] = ['icon' => 'exclamation-triangle', 'alert' => TRUE, 'text' => p(
				"Le site web est sur {website}, l'adresse de retour sur {redirect}.",
				"Le site web est sur {website}, les adresses de retour sur {redirect}.",
				count($hosts),
				['website' => '<b>'.encode($e['siteHost']).'</b>', 'redirect' => '<b>'.encode(implode(', ', $hosts)).'</b>']
			)];

		}

		foreach($e['cClientPrevious'] as $eClient) {
			$consequences[] = ['icon' => 'power', 'alert' => TRUE, 'attributes' => ['class' => 'hide', 'data-previous' => $eClient['id']], 'text' => s("{app} est désactivée et ses accès sont révoqués.", ['app' => '<b>'.encode($eClient['name']).'</b>'])];
		}

		$consequences[] = ['icon' => 'envelope', 'text' => s("{user} reçoit un e-mail avec le client_id et les droits accordés.", ['user' => '<b>'.$requester.'</b>'])];
		$consequences[] = ['icon' => 'chat-left-text', 'text' => s("Votre message entre dans les échanges de la demande, qui se ferment.")];

		return '<div data-api-request-weigh>'.\main\DesignUi::getWeigh(
			'info',
			'plug-fill',
			NULL,
			NULL,
			$consequences,
			[s("Chaque structure autorise ensuite l'application elle-même.")],
			NULL
		).'</div>';

	}

	/**
	 * L'e-mail de l'accord porte le client_id, les droits accordés et ceux que l'équipe a retirés, et cite son message.
	 */
	public function getAcceptedMail(ClientRequest $e, ClientRequestMessage $eClientRequestMessage): array {

		$e->expects(['id', 'appName', 'client' => ['clientId'], 'rightsGranted', 'rightsRequested']);

		$oauth = new OauthUi();

		$rightsGranted = $e['rightsGranted'];
		$rightsRequested = $e['rightsRequested'];

		$granted = [];
		$refused = [];

		foreach($rightsRequested as $domain => $rights) {

			foreach($rights['usages'] as $usage => $right) {

				$rightGranted = $rightsGranted[$domain]['usages'][$usage] ?? NULL;
				$label = $oauth->getDomainLabel($usage)[0];

				if($rightGranted !== NULL) {
					$granted[] = $label.', '.mb_strtolower($oauth->getRightLabel($usage, $rightGranted));
				}

				if($rightGranted === NULL) {
					$refused[] = $label.', '.mb_strtolower($oauth->getRightLabel($usage, $right));
				} else if($rightGranted !== $right) {
					$refused[] = s("{usage}, écriture", ['usage' => $label]);
				}

			}

		}

		$facts = [s("Droits accordés") => implode('<br/>', $granted)];

		if($refused !== []) {
			$facts[s("Non accordé")] = implode('<br/>', $refused);
		}

		return [
			'title' => s("Votre demande d'accès à l'API pour {app} est accordée", ['app' => $e['appName']]),
			'heroTitle' => s("Demande accordée"),
			'content' => '<p>'.s("Bonjour,").'</p><p>'.s("L'équipe de Ouvretaferme a accordé votre demande d'accès à l'API pour {app}. Voici l'identifiant de l'application, à poser dans sa configuration OAuth.", ['app' => '<b>'.encode($e['appName']).'</b>']).'</p>',
			'valueLabel' => s("client_id"),
			'value' => encode($e['client']['clientId']),
			'facts' => $facts,
			'quote' => $eClientRequestMessage->empty() ? NULL : \util\TextUi::multiline($eClientRequestMessage['content']),
			'buttonLabel' => s("Voir ma demande"),
			'buttonUrl' => \Lime::getUrl().self::url($e),
			'buttonNote' => s("La documentation de l'API explique la suite : {link}", ['link' => '<a href="https://ouvretaferme.gitbook.io/ouvretaferme">ouvretaferme.gitbook.io</a>']),
		];

	}

	/**
	 * L'e-mail du refus cite le motif.
	 */
	public function getRefusedMail(ClientRequest $e, ClientRequestMessage $eClientRequestMessage): array {

		$e->expects(['id', 'appName']);

		return [
			'title' => s("Votre demande d'accès à l'API pour {app} n'est pas accordée", ['app' => $e['appName']]),
			'heroTitle' => s("Demande refusée"),
			'content' => '<p>'.s("Bonjour,").'</p><p>'.s("L'équipe de Ouvretaferme n'a pas accordé votre demande d'accès à l'API pour {app}, pour la raison suivante.", ['app' => '<b>'.encode($e['appName']).'</b>']).'</p>',
			'quote' => \util\TextUi::multiline($eClientRequestMessage['content']),
			'buttonLabel' => s("Voir ma demande"),
			'buttonUrl' => \Lime::getUrl().self::url($e),
		];

	}

	public function getTeamMail(ClientRequest $e): array {

		$e->expects(['id', 'appName', 'user' => ['firstName', 'lastName', 'email'], 'organization', 'website', 'privacyUrl', 'redirectUris', 'description', 'cClientRequestScope']);

		$oauth = new OauthUi();

		$reasons = '';

		foreach($e['cClientRequestScope'] as $eClientRequestScope) {

			[$usage, $right] = explode(':', $eClientRequestScope['scope']['name']);

			$reasons .= '<li><b>'.$oauth->getDomainLabel($usage)[0].', '.mb_strtolower($oauth->getRightLabel($usage, $right)).'</b><br/>'.encode($eClientRequestScope['reason']).'</li>';

		}

		$requester = \user\UserUi::name($e['user']);

		if($e['organization'] !== NULL) {
			$requester .= ', '.encode($e['organization']);
		}

		return [
			'title' => s("Demande d'accès à l'API pour {app}", ['app' => $e['appName']]),
			'content' => '<p>'.s("Une demande d'identifiants OAuth vient d'arriver. Répondez au demandeur depuis la page de la demande.").'</p>'.
				'<p><b>'.s("Ce que fait l'application").'</b><br/>'.\util\TextUi::multiline($e['description']).'</p>'.
				'<p><b>'.s("Droits demandés").'</b></p><ul>'.$reasons.'</ul>',
			'facts' => [
				s("Application") => encode($e['appName']),
				s("Demandé par") => $requester,
				s("Adresse e-mail") => encode($e['user']['email']),
				s("Site web") => encode($e['website']),
				s("Confidentialité") => encode($e['privacyUrl']),
				s("Adresses de retour") => implode('<br/>', array_map(encode(...), $e['redirectUris'])),
			],
			'buttonLabel' => s("Voir la demande"),
			'buttonUrl' => \Lime::getUrl().'/api/admin/request/'.$e['id'],
			'footer' => FALSE,
		];

	}

	/**
	 * Le nom de l'application est posé entre accents graves, sans accent grave ni retour à la ligne : un
	 * `@everyone` ou un lien qu'il porterait se lit comme du texte, le message ne fixant pas `allowed_mentions`.
	 */
	public function getTeamDiscord(ClientRequest $e): string {

		$e->expects(['id', 'appName']);

		$appName = str_replace(['`', "\r", "\n"], ['', ' ', ' '], $e['appName']);

		return '🔌 '.s("Nouvelle demande d'accès à l'API pour {app}.", ['app' => '`'.$appName.'`']).' '.\Lime::getUrl().'/api/admin/request/'.$e['id'];

	}

	public static function p(string $property): \PropertyDescriber {

		$d = ClientRequest::model()->describer($property, [
			'organization' => s("Organisation"),
			'appName' => s("Nom de l'application"),
			'description' => s("Ce que fait l'application"),
			'website' => s("Site web"),
			'privacyUrl' => s("Politique de confidentialité"),
			'redirectUris' => s("Adresses de retour"),
		]);

		switch($property) {

			case 'organization' :
				$d->placeholder = s("Entreprise ou association");
				break;

			case 'appName' :
				$d->labelAfter = \util\FormUi::info(s("Nom qui s'affichera sur l'écran d'autorisation"));
				break;

			case 'description' :
				$d->placeholder = s("À qui elle sert, ce qu'elle lit et ce qu'elle écrit dans Ouvretaferme");
				break;

			case 'website' :
				$d->placeholder = 'https://';
				break;

			case 'privacyUrl' :
				$d->placeholder = 'https://';
				$d->labelAfter = \util\FormUi::info(s("La page qui dit ce que l'application fait des données qu'elle lit"));
				break;

			case 'redirectUris' :
				$d->field = fn(\util\FormUi $form, ClientRequest $e) => $form->textarea('redirectUris', implode("\n", $e['redirectUris']), ['placeholder' => "https://\nhttp://127.0.0.1:3000/"]).\util\FormUi::info(s("Une adresse par ligne, en HTTPS, sauf http://127.0.0.1 pour le développement."));
				break;

		}

		return $d;

	}

}
?>
