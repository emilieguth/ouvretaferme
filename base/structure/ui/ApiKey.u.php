<?php
namespace structure;

class ApiKeyUi {

	use \Notifiable;

	/**
	 * Trois onglets, clés, applications et historique, et celui des webhooks, rendu à part par
	 * `WebhookUi` et reçu en `$webhooks`, dans des panneaux rendus d'un coup : `Lime.Tab`
	 * retient l'onglet ouvert sous l'`id` du `.tabs`, et `$tab` force celui d'un lien qui doit y arriver
	 * (la pagination de l'historique, le retour d'une création de clé), comme
	 * `website/ui/Manage.u.php`.
	 */
	public function getManage(Structure $eStructure, \user\User $eUserOnline, \Collection $cAccessToken, \Collection $cAccessTokenRevoked, \Collection $cAccessTokenApplication, ?string $jwt, array $limitsReached, ?int $dayLimit, \Collection $cLog, int $nLog, int $logPage, float $nLogPage, ?string $tab = NULL, bool $tosPending = FALSE, array $apiKeyTabs = [], array $closedPage = [], ?string $webhooks = NULL, int $nWebhook = 0): string {

		\Asset::css('structure', 'apiKey.css');
		\Asset::js('structure', 'apiKey.js');

		// Sans l'offre qui ouvre l'API, la page de son écran fermé : les clés et les applications restent à révoquer
		$closed = ($closedPage !== []);

		if($cAccessToken->empty() and $cAccessTokenRevoked->empty() and $cAccessTokenApplication->empty()) {

			$start = '<p>'.s("Une clé d'API personnelle relie un tableur, un site ou un logiciel aux données de <b>{value}</b>.", encode($eStructure['name'])).'</p>';
			$start .= '<p>'.s("Vous retrouvez aussi l'historique des appels, chaque requête reçue avec sa réponse.").'</p>';
			$start .= '<p>'.$this->getWriteAccess($eStructure).'</p>';

			$buttons = '<a href="/structure/apiKey:create?structure='.$eStructure['id'].'" class="btn btn-primary btn-xl">'.s("Créer ma première clé d'API personnelle").'</a>';
			$buttons .= '<a href="https://ouvretaferme.gitbook.io/ouvretaferme" class="btn btn-outline-primary btn-xl">'.s("Consulter la documentation de l'API").'</a>';

			return \main\DesignUi::getStartPoster(
				title: s("Les intégrations de {siteName}"),
				word: s("intégrations"),
				content: $start,
				buttons: $buttons,
				friend: 'carte-bancaire',
				tools: [
					['key', s("Vos clés"), s("Chacune avec ses accès, en lecture ou en écriture, révocable à tout moment"), 'settings'],
					['plug', s("Les applications reliées"), s("Celles que vous avez autorisées à travailler sur la structure"), 'settings'],
				],
				toolsLayout: 'cards',
				friendAbove: TRUE
			).implode('', self::notify('getApiKeyStart', $eStructure, $eUserOnline, $apiKeyTabs));

		}

		$tabs = \main\DesignUi::getTabItem('keys', '<span class="tab-item-name">'.s("Clés").'</span> '.\main\DesignUi::getCounter($cAccessToken->count()), TRUE);
		$tabs .= \main\DesignUi::getTabItem('applications', '<span class="tab-item-name">'.s("Applications").'</span> '.\main\DesignUi::getCounter($cAccessTokenApplication->count()));
		$tabs .= \main\DesignUi::getTabItem('history', '<span class="tab-item-name">'.s("Historique").'</span>');

		// L'onglet des abonnements ne se rend que s'il y a des événements à recevoir (`apiKey.p.php`)
		if($webhooks !== NULL) {
			$tabs .= \main\DesignUi::getTabItem('webhooks', '<span class="tab-item-name">'.s("Webhooks").'</span> '.\main\DesignUi::getCounter($nWebhook));
		}

		// Les onglets d'un autre package (`ApiKeyLib::fillManage()`), chacun avec son nombre et son panneau
		$tabsExtra = array_merge(...self::notify('getApiKeyTabs', $eStructure, $eUserOnline, $apiKeyTabs));

		foreach($tabsExtra as $key => $tabExtra) {
			$tabs .= \main\DesignUi::getTabItem($key, '<span class="tab-item-name">'.$tabExtra['label'].'</span> '.\main\DesignUi::getCounter($tabExtra['count']));
		}

		$tools = '<div class="flex-buttons">';
			$tools .= '<a href="https://ouvretaferme.gitbook.io/ouvretaferme" class="btn btn-outline-primary">'.\Asset::icon('book').' '.s("Documentation").'</a>';
			if($closed === FALSE) {
				$tools .= '<a href="/structure/apiKey:create?structure='.$eStructure['id'].'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Générer une clé").'</a>';
			}
		$tools .= '</div>';

		$panels = '<div class="tab-panel selected" data-tab="keys">'.$this->getKeys($eStructure, $eUserOnline, $cAccessToken, $cAccessTokenRevoked, $jwt, $closed).'</div>';
		$panels .= '<div class="tab-panel" data-tab="applications">'.$this->getApplications($eStructure, $cAccessTokenApplication).'</div>';
		$panels .= '<div class="tab-panel" data-tab="history">'.$this->getHistory($eStructure, $cLog, $nLog, $logPage, $nLogPage).'</div>';

		if($webhooks !== NULL) {
			$panels .= '<div class="tab-panel" data-tab="webhooks">'.$webhooks.'</div>';
		}

		foreach($tabsExtra as $key => $tabExtra) {
			$panels .= '<div class="tab-panel" data-tab="'.$key.'">'.$tabExtra['panel'].'</div>';
		}

		// L'API refuse alors tout appel : plus de plafond à suivre, l'offre se présente à leur place
		$h = $closed ? $this->getLocked($eStructure, $closedPage) : $this->getUsage($limitsReached, $dayLimit);

		if($tosPending) {
			$h .= $this->getTos($eStructure);
		}

		$h .= \main\DesignUi::getPageTabs($tabs, tools: $tools, panels: $panels, attributes: [
			'id' => 'apiKey-manage',
			'onrender' => 'Lime.Tab.restore(this, "keys", '.($tab === NULL ? 'null' : '"'.$tab.'"').')'
		]);

		return $h;

	}

	protected function getKeys(Structure $eStructure, \user\User $eUserOnline, \Collection $cAccessToken, \Collection $cAccessTokenRevoked, ?string $jwt, bool $closed): string {

		$h = ($jwt === NULL) ? '' : $this->getCreatedBanner('api-key-created', s("Votre clé API a été générée"), s("Copiez cette clé maintenant : elle ne sera plus jamais affichée par la suite."), $jwt, s("Clé copiée"));

		if($cAccessToken->empty()) {

			$h .= \main\DesignUi::getBlockEmpty(
				s("Aucune clé active"),
				s("Une clé relie un tableur, un site ou un logiciel aux données de la structure, avec les accès que vous lui donnez.")
			);

		} else {

			$h .= '<div class="util-cards util-cards-1 mb-2">';

				foreach($cAccessToken as $eAccessToken) {
					$h .= $this->getItem($eStructure, $eUserOnline, $eAccessToken, $closed);
				}

			$h .= '</div>';

		}

		$h .= $this->getRevoked($eUserOnline, $cAccessTokenRevoked);

		return $h;

	}

	/** Ce que la bêta ouvre à la structure, en lecture et en écriture. */
	private function getWriteAccess(Structure $eStructure): string {

		if($eStructure->acceptApiWrite()) {
			return s("L'API est en bêta, et votre structure participe à celle de l'écriture : les accès en lecture et en écriture lui sont ouverts.");
		} else if(
			$eStructure->acceptApiScope('production:write') and
			$eStructure->acceptApiScope('accounting.proof:write')
		) {
			return s("L'API est en bêta. Vos clés peuvent lire et modifier la production, lire et déposer les justificatifs, et seulement lire le reste.");
		} else if($eStructure->acceptApiScope('production:write')) {
			return s("L'API est en bêta. Vos clés peuvent lire et modifier la production, et seulement lire le reste.");
		} else if($eStructure->acceptApiScope('learning:write')) {
			return s("L'API est en bêta. Vos formations s'ouvrent en lecture et en écriture, les autres accès en lecture seule. Leur écriture viendra plus tard.");
		} else if($eStructure->acceptApiScope('accounting.proof:write')) {
			return s("L'API est en bêta. Les justificatifs s'ouvrent en lecture et en dépôt, les autres accès en lecture seule. Leur écriture viendra plus tard.");
		} else {
			return s("L'API est en bêta : seuls les accès en lecture sont disponibles, ceux en écriture le seront ultérieurement.");
		}

	}

	protected function getItem(Structure $eStructure, \user\User $eUserOnline, \api\AccessToken $eAccessToken, bool $closed): string {

		$isExpired = $eAccessToken['isExpired'] ?? FALSE;
		$expiresSoon = $eAccessToken['expiresSoon'] ?? FALSE;

		$created = s("Créée le {value}", \util\DateUi::numeric($eAccessToken['createdAt'], \util\DateUi::DATE));

		if($isExpired) {
			$accent = ' util-deck-accent-danger';
			$state = s("Expirée le {value}", \util\DateUi::numeric($eAccessToken['expiryDateTime'], \util\DateUi::DATE));
		} else if($expiresSoon and $closed === FALSE) {
			// Sans l'offre, l'API refuse déjà les appels de la clé : son expiration proche n'alerte plus, la date reste à côté
			$accent = ' util-deck-accent-warning';
			$state = \Asset::icon('exclamation-triangle-fill').' '.s("Expire le {value}", \util\DateUi::numeric($eAccessToken['expiryDateTime'], \util\DateUi::DATE));
		} else {
			$accent = '';
			$state = NULL;
		}

		$more = $this->getHolder($eUserOnline, $eAccessToken);

		$scopes = [];

		foreach($eAccessToken['accesses'] ?? [] as $domain => $right) {
			$scopes[] = $this->getScope($domain, $right);
		}

		if($scopes !== []) {
			$more .= '<p>'.implode(' ', $scopes).'</p>';
		}

		$aside = $created;

		if($state === NULL) {
			$aside .= '<br/>'.s("Expire le {value}", \util\DateUi::numeric($eAccessToken['expiryDateTime'], \util\DateUi::DATE));
		}

		$h = '<div class="util-deck'.$accent.'">';

			$h .= \main\DesignUi::getDeckHead('key-fill', $isExpired ? 'inactive' : 'settings', encode($eAccessToken['name'] ?? s("Clé sans nom")), aside: $aside, more: $more);

			if($state !== NULL) {
				$h .= '<div class="util-deck-band util-deck-band-state">'.$state.'</div>';
			}

			if($eAccessToken->assertRevoke()) {

				$h .= '<div class="util-deck-band util-deck-band-doors">';

					// Renouveler crée une clé, ce que l'offre seule ouvre
					if($isExpired and $closed === FALSE) {
						$h .= '<a href="/structure/apiKey:create?structure='.$eStructure['id'].'&renew='.$eAccessToken['id'].'" class="btn btn-sm btn-light">'.\Asset::icon('arrow-clockwise').' '.s("Renouveler").'</a>';
					}

					$h .= '<a data-ajax="/structure/apiKey:doRevoke" post-structure="'.$eStructure['id'].'" post-id="'.$eAccessToken['id'].'" class="btn btn-sm btn-danger-light" data-confirm="'.s("Voulez-vous vraiment révoquer cette clé ? Elle ne pourra plus être utilisée une fois révoquée.").'">'.\Asset::icon('trash').' '.s("Révoquer").'</a>';

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Au-dessus des listes, quand une clé ou une application du connecté dépose des justificatifs et qu'il n'a pas
	 * accepté les dernières CGU et CGV : l'API refuse ses dépôts (`Proof_0_1beta`, `tos_pending`) jusqu'à ce
	 * « J'accepte », qui vaut pour toutes.
	 */
	protected function getTos(Structure $eStructure): string {

		$h = '<div class="util-block-todo">';
			$h .= '<p>'.s("Les justificatifs que déposent vos clés et vos applications sont refusés tant que vous n'avez pas accepté les dernières conditions générales.").'</p>';
			$h .= '<p class="util-annotation">'.s("Pour qu'elles déposent de nouveau, acceptez les <linkUse>conditions générales d'utilisation du&nbsp;{dateUse}</linkUse> et les <linkSale>conditions générales de vente du&nbsp;{dateSale}</linkSale>. Les justificatifs envoyés par l'API peuvent être lus par l'intelligence artificielle de Mistral ou d'Anthropic, sur leurs serveurs.", \user\TosUi::getLatestLinks()).'</p>';
			$h .= '<a data-ajax="/structure/apiKey:doAcceptTos" post-structure="'.$eStructure['id'].'" class="btn">'.s("J'accepte").'</a>';
		$h .= '</div>';

		return $h;

	}

	protected function getHolder(\user\User $eUserOnline, \api\AccessToken $eAccessToken): string {

		if($eAccessToken['user']->is($eUserOnline)) {
			return '';
		}

		return '<p class="util-annotation">'.s("Créée par {value}", \user\UserUi::name($eAccessToken['user'])).'</p>';

	}

	protected function getRevoked(\user\User $eUserOnline, \Collection $cAccessTokenRevoked): string {

		if($cAccessTokenRevoked->empty()) {
			return '';
		}

		$count = $cAccessTokenRevoked->count();

		$h = '<div class="util-deck mb-3">';

			$h .= \main\DesignUi::getDeckHead('key-fill', 'muted', p("{value} clé révoquée", "{value} clés révoquées", $count), toggle: \main\DesignUi::getDeckToggle());

			$h .= '<div class="util-deck-fold">';

				foreach($cAccessTokenRevoked as $eAccessToken) {
					$h .= $this->getRevokedItem($eUserOnline, $eAccessToken);
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getApplications(Structure $eStructure, \Collection $cAccessTokenApplication): string {

		if($cAccessTokenApplication->empty()) {

			$h = \main\DesignUi::getBlockEmpty(
				s("Aucune application autorisée"),
				s("Les applications que vous autorisez à accéder aux données de la structure s'afficheront ici, avec leurs accès.")
			);

		} else {

			$h = '<div class="util-cards util-cards-1">';

				foreach($cAccessTokenApplication as $eAccessToken) {
					$h .= $this->getApplication($eStructure, $eAccessToken);
				}

			$h .= '</div>';

		}

		$h .= '<div class="util-block-optional mt-2">';
			$h .= '<h3>'.s("Vous avez développé une application et souhaitez la déployer ?").'</h3>';
			$h .= '<a href="'.\Lime::getUrl().'/api/demande" class="btn btn-outline-primary">'.s("Demander des accès pour mon application").'</a>';
		$h .= '</div>';

		return $h;

	}

	protected function getApplication(Structure $eStructure, \api\AccessToken $eAccessToken): string {

		$more = '<p class="util-annotation">'.s("Autorisée par {value}", \user\UserUi::name($eAccessToken['user'])).'</p>';

		$scopes = [];

		foreach($eAccessToken['accesses'] as $domain => $right) {
			$scopes[] = $this->getScope($domain, $right);
		}

		if($scopes !== []) {
			$more .= '<p>'.implode(' ', $scopes).'</p>';
		}

		$aside = '';

		if($eAccessToken['authorizedAt'] !== NULL) {
			$aside .= s("Autorisée le {value}", \util\DateUi::numeric($eAccessToken['authorizedAt'], \util\DateUi::DATE)).'<br/>';
		}

		if($eAccessToken['lastCall'] === NULL) {
			$aside .= s("Aucun appel ces {value} derniers jours", \api\ApiSetting::LOG_RETENTION_DAYS);
		} else {
			$aside .= s("Dernier appel le {value}", \util\DateUi::numeric($eAccessToken['lastCall']));
		}

		$name = encode(self::getApplicationName($eAccessToken));

		$h = '<div class="util-deck">';

			$h .= \main\DesignUi::getDeckHead('plug-fill', 'settings', $name, aside: $aside, more: $more, titleAttributes: ['class' => 'text-break']);

			$h .= '<div class="util-deck-band util-deck-band-doors">';
				$h .= $this->getRevokeApplication($eStructure, $eAccessToken, s("Voulez-vous vraiment retirer à {value} l'accès à l'API ? L'application devra demander une nouvelle autorisation pour y accéder.", $name));
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le nom d'une application autorisée. Un client enregistré seul (RFC 7591) choisit le sien, qui ne prouve rien : il
	 * se désigne par l'hôte qui a reçu son code (`ApiKeyLib::fillApplicationHosts()`), comme au consentement.
	 */
	public static function getApplicationName(\api\AccessToken $eAccessToken): string {

		if($eAccessToken['client']['isDynamic'] === FALSE) {
			return $eAccessToken['client']['name'];
		}

		if($eAccessToken['redirectHost'] === NULL) {
			return s("Application enregistrée seule");
		}

		// Le consentement dit « l'application installée sur cet ordinateur » : seule en titre, la phrase garde son nom
		if(in_array($eAccessToken['redirectHost'], \api\Client::LOOPBACK_HOSTS, TRUE)) {
			return s("Application installée sur cet ordinateur");
		}

		return new \api\AuthorizeUi()->getClientName($eAccessToken['client'], $eAccessToken['redirectHost']);

	}

	/**
	 * Le geste qui retire son accès à une application autorisée, que la page de l'IA reprend (`doRevokeApplication`).
	 */
	public function getRevokeApplication(Structure $eStructure, \api\AccessToken $eAccessToken, string $confirm): string {
		return '<a data-ajax="/structure/apiKey:doRevokeApplication" post-structure="'.$eStructure['id'].'" post-client="'.$eAccessToken['client']['id'].'" post-user="'.$eAccessToken['user']['id'].'" class="btn btn-sm btn-danger-light" data-confirm="'.$confirm.'">'.\Asset::icon('trash').' '.s("Révoquer l'accès").'</a>';
	}

	protected function getRevokedItem(\user\User $eUserOnline, \api\AccessToken $eAccessToken): string {

		$h = '<div class="util-deck-row util-deck-row-top">';

			$h .= '<div class="util-icon util-icon-round util-icon-muted">'.\Asset::icon('key-fill').'</div>';

			$h .= '<div class="util-deck-row-name">';

				$h .= encode($eAccessToken['name'] ?? s("Clé sans nom"));

				$h .= $this->getHolder($eUserOnline, $eAccessToken);

				$scopes = [];

				foreach($eAccessToken['accesses'] as $domain => $right) {
					$scopes[] = $this->getScope($domain, $right);
				}

				if($scopes !== []) {
					$h .= '<p>'.implode(' ', $scopes).'</p>';
				}

			$h .= '</div>';

			$h .= '<div class="util-deck-aside">';

				$h .= s("Créée le {value}", \util\DateUi::numeric($eAccessToken['createdAt'], \util\DateUi::DATE));
				$h .= '<br/>';

				if($eAccessToken['revokedAt'] === NULL) {
					$h .= s("Révoquée");
				} else {
					$h .= s("Révoquée le {value}", \util\DateUi::numeric($eAccessToken['revokedAt'], \util\DateUi::DATE));
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getScope(string $domain, ?string $right = NULL): string {

		[$class, $text, $icon] = $this->getScopeLabel($domain);

		$h = '<span class="badge-split color-'.$class.'">';
			$h .= '<span class="badge '.\main\DesignUi::getBadgeTint($class).'">'.\Asset::icon($icon).' '.$text.'</span>';
			if($right !== NULL) {
				$h .= '<span class="badge-split-detail">'.new \api\OauthUi()->getRightLabel($domain, $right).'</span>';
			}
		$h .= '</span>';

		return $h;

	}

	protected function getHistory(Structure $eStructure, \Collection $cLog, int $nLog, int $logPage, float $nLogPage): string {

		if($nLog === 0) {

			return \main\DesignUi::getBlockEmpty(
				s("Aucun appel ces {value} derniers jours", \api\ApiSetting::LOG_RETENTION_DAYS),
				s("Les appels que les clés et les applications tierces de la structure font à l'API s'afficheront ici.")
			);

		}

		$h = '<p class="util-annotation">'.p("{value} appel sur les {days} derniers jours", "{value} appels sur les {days} derniers jours", $nLog, ['days' => \api\ApiSetting::LOG_RETENTION_DAYS]).'</p>';

		$h .= '<table class="tr-even apiKey-log">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th>'.s("Appel").'</th>';
					$h .= '<th class="hide-sm-down">'.s("Clé").'</th>';
					$h .= '<th class="hide-sm-down text-end">'.s("Durée").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($cLog as $eLog) {
				$h .= $this->getLog($eStructure, $eLog);
			}

		$h .= '</table>';

		$h .= \util\TextUi::pagination($logPage, $nLogPage, \util\HttpUi::setArgument(LIME_REQUEST, 'tab', 'history'));

		return $h;

	}

	/**
	 * L'offre qui ouvre l'API, en tête des listes qui restent : l'affiche de l'écran fermé, posée sur la forme des
	 * cartes de clés.
	 */
	protected function getLocked(Structure $eStructure, array $closedPage): string {

		$text = function(?string $offer, ?string $endDate, bool $trial): string {

			if($offer === NULL) {
				return s("L'API refuse les appels de vos clés et de vos applications.");
			} else if($trial) {
				return s("Depuis la fin de votre essai le {date}, l'API refuse les appels de vos clés et de vos applications.", ['date' => \util\DateUi::numeric($endDate)]);
			} else {
				return s("Depuis la fin de votre offre {offer} le {date}, l'API refuse les appels de vos clés et de vos applications.", ['offer' => $offer, 'date' => \util\DateUi::numeric($endDate)]);
			}

		};

		$poster = implode('', StructureUi::getObserverEntries('getClosedPosterEntries', $eStructure, $closedPage, s("Vos intégrations reprennent avec l'offre"), s("avec l'offre"), $text));

		return self::getLockedPoster($poster, array_merge(...array_fill(0, 2, [[9, [14, 6]], [7, [12, 6]], [10, [13, 6]]])));

	}

	/**
	 * L'affiche d'une offre sur des cartes grisées, chacune sa pastille, son titre et sa légende, que la page de l'IA
	 * reprend. `$cards` donne pour chaque carte la largeur de son titre et celles de sa légende.
	 */
	public static function getLockedPoster(string $poster, array $cards): string {

		\Asset::css('structure', 'apiKey.css');

		$shapes = '';

		foreach($cards as [$title, $widths]) {

			$shapes .= '<div class="apiKey-locked-card">';
				$shapes .= '<span class="apiKey-locked-icon"></span>';
				$shapes .= '<div class="apiKey-locked-body">'.\main\DesignUi::getLockedTitle($title).\main\DesignUi::getLockedLegend($widths).'</div>';
			$shapes .= '</div>';

		}

		return '<div class="apiKey-locked">'.\main\DesignUi::getLockedPoster($shapes, $poster).'</div>';

	}

	protected function getUsage(array $limitsReached, ?int $dayLimit): string {

		// SUM() rend NULL sur une fenêtre sans appel
		$minute = $limitsReached['minute'] ?? 0;
		$day = $limitsReached['day'] ?? 0;

		$h = \main\DesignUi::getActionBar(
			'<h2>'.s("Utilisation de l'API").'</h2>',
			'<div class="util-annotation">'.s("Relevé du {value}", \util\DateUi::numeric(\Clock::datetime())).'</div>',
			'mb-1'
		);

		$figures = [];

		$figures[] = $this->getUsageFigure(s("Appels cette minute"), $minute, \api\ApiSetting::getMinuteLimit());

		if($dayLimit === NULL) {
			$figures[] = \main\DesignUi::getFigureTarget((string)$day, s("Sans plafond pour cette structure"), NULL, s("Appels aujourd'hui"));
		} else {
			$figures[] = $this->getUsageFigure(s("Appels aujourd'hui"), $day, $dayLimit);
		}

		$h .= \main\DesignUi::getFigures($figures, 'mb-1', layout: '2');

		$h .= '<p class="util-annotation mb-2">'.s("Une fois un plafond atteint, l'API refuse les appels suivants.").' '.s("En complément de ces plafonds, l'API n'accepte pas plus de {value} appels par seconde.", \api\ApiSetting::RATE_LIMIT_SECOND).'</p>';

		return $h;

	}

	protected function getUsageFigure(string $label, int $value, int $max): string {
		return \main\DesignUi::getFigureLimit($value, $max, $label, s("Plafond atteint"));
	}

	protected function getLog(Structure $eStructure, \api\Log $eLog): string {

		// Une clé personnelle a un nom, le jeton d'une application tierce non. `token` peut aussi
		// arriver élément vide, et y lire une propriété lève un warning qui casse le JSON de toute
		// réponse ajax.
		if($eLog['token']->empty()) {
			$key = '<span class="color-muted">'.s("Application tierce").'</span>';
		} else if($eLog['token']['name'] === NULL) {
			$key = encode($eLog['token']['client']['name']);
		} else {
			$key = encode($eLog['token']['name']);
		}

		$time = match($eLog['status']) {
			\api\Log::CREATED => '',
			default => s("{value} s", round($eLog['time'], 3))
		};

		$h = '<tr>';

			$h .= '<td class="td-min-content apiKey-log-date">'.\util\DateUi::numeric($eLog['createdAt']).'</td>';

			$h .= '<td class="apiKey-log-request">';

				$h .= $this->getLogExpand($eStructure, $eLog);

				// La clé et la durée sont redonnées ici parce que leurs colonnes disparaissent sous 768px
				$h .= '<div class="apiKey-log-meta hide-md-up">'.$key.($time === '' ? '' : ' · '.$time).'</div>';

				$h .= '<div id="apiKey-log-response-'.$eLog['id'].'" class="apiKey-log-response hide"></div>';

			$h .= '</td>';

			$h .= '<td class="td-min-content apiKey-log-key hide-sm-down">'.$key.'</td>';

			$h .= '<td class="td-min-content text-end apiKey-log-time hide-sm-down">'.$time.'</td>';

		$h .= '</tr>';

		return $h;

	}

	protected function getLogExpand(Structure $eStructure, \api\Log $eLog): string {

		$line = $this->getLogStatus($eLog);
		$line .= '<span class="apiKey-log-method">'.strtoupper($eLog['requestMethod']).'</span>';
		$line .= '<span class="apiKey-log-url">'.encode($eLog['requestUrl']).'</span>';

		// Un appel interrompu n'a pas de réponse à montrer, et le corps d'une réponse réussie s'efface
		// avant sa ligne
		if($eLog['status'] === \api\Log::CREATED or $eLog['hasResponseBody'] === FALSE) {
			return '<div class="apiKey-log-line">'.$line.'</div>';
		}

		$url = '/structure/apiKey:logResponse?structure='.$eStructure['id'].'&id='.$eLog['id'];

		$h = '<a id="apiKey-log-expand-'.$eLog['id'].'" class="apiKey-log-line" data-action="apiKey-log-expand" data-log="'.$eLog['id'].'" data-url="'.$url.'">';
			$h .= $line;
			$h .= '<span class="apiKey-log-chevron">'.\Asset::icon('chevron-down').'</span>';
		$h .= '</a>';

		return $h;

	}

	protected function getLogStatus(\api\Log $eLog): string {

		return match($eLog['status']) {
			\api\Log::SUCCESS => '<span class="badge badge-success">'.$eLog['responseStatusCode'].'</span>',
			\api\Log::ERROR => '<span class="badge badge-danger">'.$eLog['responseStatusCode'].'</span>',
			\api\Log::RATE_LIMIT => '<span class="badge badge-warning">'.$eLog['responseStatusCode'].'</span>',
			\api\Log::CREATED => '<span class="badge badge-neutral">'.s("Interrompu").'</span>'
		};

	}

	/**
	 * Une valeur que la page ne montre qu'une fois, à copier : la clé qui vient d'être créée, le secret de
	 * signature d'un abonnement (`WebhookUi`).
	 */
	public function getCreatedBanner(string $id, string $title, string $warning, string $value, string $copied): string {

		$content = '<p class="apiKey-created-warning">'.$warning.'</p>';

		$content .= '<div class="apiKey-created-value">';
			$content .= '<div class="apiKey-created-token" id="'.$id.'-value">'.encode($value).'</div>';
			$content .= \util\TextUi::copy('#'.$id.'-value', $copied, s("Copier"), 'btn btn-primary apiKey-created-copy', tag: 'span');
		$content .= '</div>';

		return \main\DesignUi::getAccentCard('success', $id, \Asset::icon('check-circle-fill').' '.$title, $content);

	}

	public function create(Structure $eStructure, \api\AccessToken $eAccessTokenRenew, bool $tosFeature = FALSE): \Panel {

		\Asset::css('structure', 'apiKey.css');
		\Asset::js('structure', 'apiKey.js');

		$form = new \util\FormUi();

		$h = $form->openAjax('/structure/apiKey:doCreate', ['autocomplete' => 'off']);

			$h .= $form->hidden('structure', $eStructure['id']);

			if($eAccessTokenRenew->notEmpty()) {

				$title = \Asset::icon('arrow-clockwise').' '.s("Renouvellement d'une clé expirée");
				$content = '<p>'.s("Le nom et les accès de <b>{value}</b> sont repris ci-dessous. La clé expirée reste à révoquer une fois la nouvelle en place.", encode($eAccessTokenRenew['name'] ?? '')).'</p>';
				$h .= \main\DesignUi::getAccentCard('info', NULL, $title, $content);

			}

			$h .= $form->group(
				s("Nom de la clé").\util\FormUi::asterisk(),
				$form->text('name', $eAccessTokenRenew['name'] ?? NULL, ['placeholder' => s("Ex. : Synchronisation des ventes"), 'required' => TRUE]).
				$form->help(s("Ce nom vous permet de repérer la clé dans la liste et de savoir quelle application l'utilise."))
			);

			$h .= $form->group(
				s("Quels accès pour cette clé ?").\util\FormUi::asterisk(),
				$this->getScopeGroups($form, $eStructure->getApiScopes(), $eAccessTokenRenew['accesses'] ?? [])
			);

			$h .= $form->group(
				content: \main\DesignUi::getCallout(
					'info',
					'<p>'.s("La clé est valable un an, puis elle expire automatiquement.").'</p>'.
					'<p>'.s("Elle ne sera affichée qu'une seule fois, au moment de sa création.").'</p>'
				)
			);

			// Ce que la clé déposera dans les justificatifs part à la lecture sans écran : la phrase paraît avec cet accès
			// (`apiKey.js`), et la création de la clé accepte ce qu'elle cite (`doCreate`)
			if($tosFeature) {
				$h .= $form->group(
					content: new \user\TosUi()->getFeature(\user\Tos::PROOF_API),
					attributes: [
						'data-api-key-tos' => '',
						'class' => ($eAccessTokenRenew->notEmpty() and $eAccessTokenRenew['writesProofs']) ? '' : 'hide',
					]
				);
			}

			$h .= $form->group(
				content: $form->submit(s("Générer la clé"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-api-key-create',
			title: s("Générer une clé API personnelle"),
			body: $h
		);

	}

	protected function getScopeGroups(\util\FormUi $form, array $availableScopes, array $accesses): string {

		// Seuls les domaines proposés à la structure ont leur ligne. Une ligne grisée annoncerait un
		// accès qu'elle n'a pas, et que bien souvent son type n'aura jamais : la production pour un
		// réseau, les formations pour une ferme.
		$domains = array_filter(
			['general', 'general.webhooks', 'production', 'commercialisation', 'accounting', 'accounting.proof', 'learning'],
			fn(string $domain) => (
				in_array($domain.':read', $availableScopes, TRUE) or
				in_array($domain.':write', $availableScopes, TRUE)
			)
		);

		// Une clé qui n'avait que l'écriture se renouvelle sur le choix qui la garde, avec la lecture
		// que la page émet désormais toujours avec elle
		$selectedScopes = [];

		foreach($domains as $domain) {
			$selectedScopes[$domain] = match($accesses[$domain] ?? NULL) {
				NULL => NULL,
				'read' => $domain.':read',
				'write', 'writeOnly' => $domain.':write'
			};
		}

		$h = '<div class="apiKey-domain-list">';

			foreach($domains as $domain) {

				if($this->getParentDomain($domain) === $domain) {
					$h .= '<div class="apiKey-domain">';
				} else {
					$h .= '<div class="apiKey-domain apiKey-domain-sub">';
				}

					$h .= '<div class="apiKey-domain-name">';
						$h .= $this->getScope($domain);
						$h .= '<span class="apiKey-domain-description">'.$this->getScopeDescription($domain).'</span>';
					$h .= '</div>';

					$h .= '<div class="apiKey-domain-access">'.$this->getScopeRadios($form, $domain, $availableScopes, $selectedScopes).'</div>';

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un usage ne descend pas sous l'accès que lui donne son domaine (`ApiSetting::getDomainScope()`), qui
	 * l'ouvre à l'appel : ses choix inférieurs se grisent, et `apiKey.js` les suit quand ce domaine
	 * change. Les choix d'un domaine se rangent du plus fermé au plus ouvert, chacun comprenant les précédents.
	 * La ligne garde le choix qu'on y a fait (`data-api-key-choice`), auquel elle revient quand le plancher
	 * se relâche.
	 */
	protected function getScopeRadios(\util\FormUi $form, string $domain, array $availableScopes, array $selectedScopes): string {

		$values = [];

		foreach(['read', 'write'] as $right) {
			if(in_array($domain.':'.$right, $availableScopes, TRUE)) {
				$values[$domain.':'.$right] = new \api\OauthUi()->getRightLabel($domain, $right);
			}
		}

		$floors = [];

		foreach(array_keys($values) as $scope) {
			$scopeEnclosing = \api\ApiSetting::getDomainScope($scope);
			if($scopeEnclosing !== $scope) {
				$floors[$scopeEnclosing] = $scope;
			}
		}

		$attributes = ['columns' => 3, 'placeholder' => s("Aucun accès")];

		if($floors !== []) {

			$levels = ['', ...array_keys($values)];

			$floor = 0;

			foreach($floors as $scopeEnclosing => $scopeFloor) {
				if(in_array($scopeEnclosing, $selectedScopes, TRUE)) {
					$floor = max($floor, array_search($scopeFloor, $levels, TRUE));
				}
			}

			$attributes['data-api-key-floors'] = json_encode($floors);
			$attributes['data-api-key-choice'] = $selectedScopes[$domain] ?? '';
			$attributes['callbackRadioAttributes'] = fn($option, ?string $scope) => (array_search($scope ?? '', $levels, TRUE) < $floor) ? ['disabled' => TRUE] : [];

			$selectedScope = $levels[max($floor, array_search($selectedScopes[$domain] ?? '', $levels, TRUE))];

		} else {
			$selectedScope = $selectedScopes[$domain];
		}

		return $form->radios('scopes['.$domain.']', $values, $selectedScope, $attributes);

	}

	protected function getScopeDescription(string $domain): string {

		return match($domain) {
			'general' => s("Informations générales sur la structure et son équipe"),
			'general.webhooks' => s("Votre application peut recevoir un message pour les commandes et interventions que la clé peut lire"),
			'production' => s("Planning de culture, séries, interventions et récoltes"),
			'commercialisation' => s("Clients, ventes, produits et boutiques"),
			'accounting' => s("Écritures, factures, immobilisations et TVA"),
			'accounting.proof' => s("Factures, tickets et autres pièces justificatives"),
			'learning' => s("Chapitres, leçons, dates et inscriptions")
		};

	}

	/**
	 * Le domaine qui range une ligne : le sien, ou celui qu'un usage resserre (`general.webhooks`,
	 * `accounting.proof`), sous lequel la ligne se décale et dont elle prend la couleur.
	 */
	private function getParentDomain(string $domain): string {

		if(str_contains($domain, '.')) {
			return strtok($domain, '.');
		}

		return $domain;

	}

	protected function getScopeLabel(string $scope): array {

		[$domain, ] = explode(':', $scope);

		$class = match($this->getParentDomain($domain)) {
			'general' => 'settings',
			'production' => 'production',
			'commercialisation' => 'commercialisation',
			'accounting' => 'accounting',
			'learning' => 'primary',
		};

		return [$class, ...new \api\OauthUi()->getDomainLabel($domain)];

	}

	/**
	 * Le choix de la structure à relier, sur les cartes de la sentinelle « x » : la question est la
	 * même, sur quelle structure ouvrir ce qui a été demandé.
	 */
	public function getAuthorizeChoice(\Collection $cStructure): string {

		if($cStructure->empty()) {
			return '<div class="util-empty">'.s("Vous n'administrez aucune structure qui puisse être reliée à une application.").'</div>';
		}

		return new StructureSentinelUi()->getChoice($cStructure);

	}

	/**
	 * À la place du consentement, quand un assistant relié par le connecteur MCP demande une structure qui n'ouvre ni
	 * l'API ni le connecteur, sans Gestion ni Pilotage. L'assistant n'est pas nommé : un client enregistré seul choisit son nom
	 * (RFC 7591). L'essai ouvre le connecteur : la phrase n'a pas de variante d'essai.
	 */
	public function getMcpClosed(Structure $eStructure, array $featureOffer): string {

		return implode('', StructureUi::getObserverEntries(
			'getFeatureLockEntries',
			$eStructure,
			Structure::FEATURE_MCP,
			$featureOffer,
			fn(?string $offer) => s("Relier un assistant IA à {name} est réservé aux abonnés.", ['name' => encode($eStructure['name'])]),
			// La phrase nomme déjà la structure : un bouton qui la nommerait aussi déborde sous un nom long
			TRUE
		));

	}

}
?>
