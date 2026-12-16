<?php
namespace notification;

/**
 * La cloche de la barre, son menu et le centre des notifications d'une structure.
 *
 * Le centre et le menu montrent les mêmes lignes : une notification seule, ou un groupe (D7-B) dont la
 * tête est la plus récente et porte ses sœurs dans `cNotificationGroup`. Le menu est un résumé du
 * centre, dans la même lumière (M2) : la méta y est réduite à la structure et au rôle, l'heure devient
 * « hier » ou une date au-delà du jour.
 */
class NotificationUi {

	/** Arrivée depuis la dernière visite : point, fond et gras. */
	private const UNSEEN = 'unseen';

	/** Vue à une visite précédente, pas encore cliquée : le gras seul. */
	private const PENDING = 'pending';

	/** Cliquée : plate. */
	private const READ = 'read';

	public function __construct() {

		\Asset::css('notification', 'notification.css');
		\Asset::js('notification', 'notification.js');

	}

	/**
	 * Le centre, sous la section d'où l'on vient. Sans section, le centre prend la première section
	 * accessible (NotificationLib::getSection()).
	 */
	public static function url(\structure\Structure $eStructure, ?string $section = NULL): string {

		$url = self::getBase($eStructure).'/notifications';

		if($section === NULL) {
			return $url;
		}

		return \util\HttpUi::setArgument($url, 'section', $section);

	}

	/**
	 * Un groupe a ses propres adresses, et toute autre structure celles d'une ferme, qui s'affichent
	 * sous ses sections : la page refuse l'adresse qui n'est pas celle du type.
	 */
	private static function getBase(\structure\Structure $eStructure): string {

		$eStructure->expects(['type']);

		if($eStructure['type'] === \structure\Structure::COMMUNITY) {
			return '/groupe/'.$eStructure['id'];
		}

		return '/ferme/'.$eStructure['id'];

	}

	public static function urlMenu(\structure\Structure $eStructure): string {
		return '/notification/notification:menu?id='.$eStructure['id'];
	}

	/**
	 * Les réglages, atteints par la seule roue du menu de la cloche (D2-C). Ils s'affichent sous la
	 * même section que le centre, celle d'où l'on vient.
	 */
	public static function urlSettings(\structure\Structure $eStructure, ?string $section = NULL): string {

		$url = self::getBase($eStructure).'/notifications/reglages';

		if($section === NULL) {
			return $url;
		}

		return \util\HttpUi::setArgument($url, 'section', $section);

	}

	/**
	 * La cloche, dans la barre d'une structure. Sans JavaScript, le lien mène au centre ; avec, il
	 * ouvre le menu une fois son contenu arrivé (`NotificationBell`).
	 */
	public function getBell(\structure\Structure $eStructure, int $unseen): string {

		$h = '<div data-notification-structure="'.$eStructure['id'].'" class="notification-bell">';

			$h .= '<a href="'.self::url($eStructure).'" class="nav-item" data-ajax-navigation="never" data-notification-bell="'.self::urlMenu($eStructure).'">';
				$h .= \Asset::icon('bell');
				$h .= $this->getCounter($unseen, 'solid');
			$h .= '</a>';

			$h .= '<div data-notification-menu="'.$eStructure['id'].'" class="dropdown-list notification-menu"></div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les cloches de la structure, que la vue vise pour éteindre leur pastille : une navigation ajax ne
	 * redessine pas la barre qui les porte. Un attribut et non un identifiant, parce qu'un collectif en
	 * rend deux, celle de son bandeau et celle de la barre du téléphone, chacune masquée à la largeur où
	 * l'autre paraît (`GroupTemplate::getNav()`) : un identifiant n'atteindrait que la première.
	 */
	public static function getBellSelector(\structure\Structure $eStructure): string {
		return '.notification-bell[data-notification-structure="'.$eStructure['id'].'"]';
	}

	/** Les menus des cloches de la structure, que la vue remplit tous : la cloche touchée ouvre le sien. */
	public static function getMenuSelector(\structure\Structure $eStructure): string {
		return '.notification-menu[data-notification-menu="'.$eStructure['id'].'"]';
	}

	/**
	 * Un compteur vide à zéro : `util-counter:empty` le retire, et la cloche reste à sa place.
	 */
	private function getCounter(int $number, string $tone = ''): string {
		return \main\DesignUi::getCounter($number > 0 ? $number : '', $tone);
	}

	public function getMenu(\structure\Structure $eStructure, ?string $section, \Collection $cNotificationHead, int $unseen, int $unread, array $featureOffer, bool $stamp): string {

		$h = '<div class="dropdown-title notification-menu-head">';
			$h .= '<a href="'.self::url($eStructure, $section).'" class="notification-menu-head-title">';
				$h .= s("Notifications");
				if($featureOffer === [] and $stamp) {
					$h .= implode('', \structure\StructureUi::getObserverEntries('getFeatureStampEntries', \structure\Structure::FEATURE_NOTIFICATIONS));
				}
			$h .= '</a>';
			$h .= $this->getCounter($unseen, 'solid');
			$h .= '<a href="'.self::urlSettings($eStructure, $section).'" class="notification-menu-settings">'.\Asset::icon('gear-fill').'</a>';
		$h .= '</div>';

		foreach($cNotificationHead as $eNotificationHead) {

			if($eNotificationHead['cNotificationGroup']->count() > 1) {
				$h .= $this->getMenuGroup($eNotificationHead);
			} else {
				$h .= $this->getMenuItem($eNotificationHead);
			}

		}

		// Sans l'offre Pilotage, l'affiche du centre prend la place de « Voir toutes », et le bloc d'action
		// n'existe que s'il reste une non lue. Sans notification ouverte, elle vient seule sous le titre :
		// « Aucune notification » y annoncerait le contraire de ce que l'affiche propose.
		//
		// Décidé le 22/09 sur la planche du lot 9, sans le constat vide depuis le 2026-11-17, avec l'affiche
		// depuis le 2026-11-18. Le menu défile au-delà de son plafond, et c'est accepté.
		if($featureOffer !== []) {

			if($cNotificationHead->notEmpty()) {
				$h .= '<div class="dropdown-divider"></div>';
			}

			if($unread > 0) {
				$h .= \main\DesignUi::getActionBar($this->getReadAll($eStructure), class: 'dropdown-block');
			}

			$h .= '<div class="dropdown-block">'.$this->getPoster($eStructure, $featureOffer).'</div>';

			return $h;

		}

		if($cNotificationHead->empty()) {
			$h .= '<div class="dropdown-text notification-menu-empty">'.s("Aucune notification").'</div>';
		}

		$h .= '<div class="dropdown-divider"></div>';

		$h .= \main\DesignUi::getActionBar(
			($unread > 0) ? $this->getReadAll($eStructure) : '',
			'<a href="'.self::url($eStructure, $section).'" class="btn btn-sm btn-primary notification-menu-all">'.s("Voir toutes").'</a>',
			'dropdown-block'
		);

		return $h;

	}

	private function getReadAll(\structure\Structure $eStructure): string {
		return '<button type="button" data-ajax="/notification/notification:doReadAll" post-id="'.$eStructure['id'].'" class="notification-menu-read-all">'.\Asset::icon('check2-all').' '.s("Tout marquer comme lu").'</button>';
	}

	/**
	 * Le pied de l'offre qui ouvre les notifications en temps réel, comme celui des Notes (`NoteUi::getLocked()`) : sans
	 * titre, la page disant déjà « Notifications », et sa phrase nomme l'offre. L'essai se propose sur la page de
	 * l'offre, où mène le pied : l'écran ne sait pas s'il reste possible.
	 */
	private function getOffer(\structure\Structure $eStructure, array $featureOffer): array {

		return \structure\StructureUi::getObserverEntries(
			'getFeaturePosterOffers',
			$eStructure,
			\structure\Structure::FEATURE_NOTIFICATIONS,
			$featureOffer,
			'',
			fn(string $offer) => s("Les notifications en temps réel sont incluses dans l'offre {offer}.", ['offer' => $offer])
		)[0];

	}

	/**
	 * L'écran fermé du centre et des réglages (piste C du 2026-11-17) : l'affiche de départ et son pied d'offre, posée
	 * sur la forme de ce que l'écran montre avec l'offre. Ce qui reste ouvert s'affiche au-dessus d'elle.
	 */
	private function getLocked(\structure\Structure $eStructure, array $featureOffer, string $shapes): string {
		return '<div class="notification-locked">'.\main\DesignUi::getLockedPoster($shapes, $this->getPoster($eStructure, $featureOffer)).'</div>';
	}

	/**
	 * L'affiche de départ, la même sur le centre, les réglages et le menu de la cloche, pour que les trois disent la
	 * même chose avec les mêmes mots (décidé le 2026-11-18). Le menu la pose sans les formes : il n'imite pas l'écran.
	 */
	private function getPoster(\structure\Structure $eStructure, array $featureOffer): string {

		return \main\DesignUi::getStartPoster(
			title: match($eStructure['type']) {
				\structure\Structure::COMMUNITY => s("Les nouvelles de votre groupe, au moment où elles arrivent"),
				\structure\Structure::PRODUCER, \structure\Structure::SHOP, \structure\Structure::AMAP => s("Les commandes et les échéances, au moment où elles arrivent")
			},
			word: s("au moment où elles arrivent"),
			content: '<p>'.match($eStructure['type']) {
				\structure\Structure::COMMUNITY => s("L'arrivée et le départ des producteurs et des membres de l'équipe s'affichent ici, et chaque membre règle ce qu'il veut recevoir."),
				\structure\Structure::PRODUCER => s("Une commande en boutique, une facture réglée, un entretien en retard. Chaque membre de l'équipe reçoit ce qui le concerne, et règle ce qu'il veut recevoir."),
				\structure\Structure::SHOP, \structure\Structure::AMAP => s("Une commande en boutique, une facture réglée. Chaque membre de l'équipe reçoit ce qui le concerne, et règle ce qu'il veut recevoir.")
			}.'</p>',
			friend: 'enveloppe',
			companion: 'luciole-classique',
			offer: $this->getOffer($eStructure, $featureOffer),
			offerLast: TRUE,
			offerFriendBesideName: TRUE,
			friendAbove: TRUE
		);

	}

	/**
	 * La forme du centre : des jours de notifications en barres neutres, assez pour que le fond descende au-delà du
	 * point où le fondu s'éteint, à toute largeur.
	 */
	private function getLockedDays(): string {

		$h = '';

		foreach(array_merge(...array_fill(0, 4, [[[22, 14], [18, 10], [20, 12]], [[16, 11]], [[24, 9], [15, 13]]])) as $items) {

			$h .= '<div class="notification-locked-day">';
				$h .= \main\DesignUi::getLockedTitle(8);

				foreach($items as [$first, $second]) {
					$h .= '<div class="notification-locked-item">'.\main\DesignUi::getLockedBar($first).\main\DesignUi::getLockedBar($second).'</div>';
				}

			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * La forme des réglages : des lignes de type, leur nom et leur description à gauche, l'interrupteur à droite.
	 */
	private function getLockedSettings(): string {

		$h = '<div class="notification-locked-settings">';

			foreach(array_merge(...array_fill(0, 4, [[12, 30], [16, 26], [10, 34], [14, 22], [18, 28]])) as [$name, $description]) {
				$h .= '<div class="notification-locked-setting">';
					$h .= '<div>'.\main\DesignUi::getLockedBar($name).\main\DesignUi::getLockedBar($description).'</div>';
					$h .= \main\DesignUi::getLockedBar(2.5);
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	private function getMenuItem(Notification $eNotification): string {

		if($eNotification['source'] !== NULL) {
			return $this->getMenuCommonItem($eNotification);
		}

		$state = self::getState($eNotification);

		$h = '<a '.$this->getRead($eNotification).' class="dropdown-item notification-menu-item '.self::getItemClass($state).'">';
			$h .= $this->getIcon($eNotification, $state);
			$h .= '<span class="notification-menu-text">';
				$h .= '<span class="notification-menu-title">'.$this->getText($eNotification).'</span>';

				$details = $this->implode($this->getDetails($eNotification));

				// Les détails nomment déjà ce qui distingue la ligne (la boutique d'une commande) : le nom
				// de groupe n'en est que le repli, sans quoi il se répéterait sous eux.
				if($details !== '') {
					$h .= '<span class="notification-menu-meta">'.$details.'</span>';
				} else {
					$h .= $this->getMenuMeta($eNotification);
				}

			$h .= '</span>';
			$h .= '<span class="notification-menu-when">'.$this->getWhen($eNotification['createdAt']).'</span>';
		$h .= '</a>';

		return $h;

	}

	/**
	 * La ligne d'une source commune se lit dans la cloche comme dans le centre (`getCommonRow()`) :
	 * son texte entier sous le titre, puis son bouton.
	 */
	private function getMenuCommonItem(Notification $eNotification): string {

		$state = self::getState($eNotification);
		$sourceUi = $this->getSourceUi($eNotification['source']);

		$h = '<div class="dropdown-item notification-menu-item notification-menu-common '.self::getItemClass($state).'">';
			$h .= $this->getIcon($eNotification, $state);
			$h .= '<div class="notification-menu-text">';
				$h .= $this->getCommonContent($eNotification, $sourceUi, menu: TRUE, read: TRUE);
				$h .= '<span class="notification-menu-meta">'.$this->implode($this->getDetails($eNotification)).'</span>';
			$h .= '</div>';
			$h .= '<span class="notification-menu-when">'.$this->getWhen($eNotification['createdAt']).'</span>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le titre, le texte et le bouton d'une ligne commune, dans la cloche comme dans le centre. Ni la
	 * ligne ni son titre ne sont des liens : le texte de l'éditeur porte les siens, et un lien dans un
	 * lien est défait par le navigateur. C'est donc le bouton qui lit la ligne, et une note sans
	 * bouton est lue dès qu'elle est vue, par sa source (`seeCommon()`).
	 *
	 * Dans la cloche, le corps porte `data-dropdown-keep` : sans lui, cliquer dans le texte pour le
	 * sélectionner fermerait le menu (`Lime.Dropdown.startCloseListener()`).
	 */
	private function getCommonContent(Notification $eNotification, object $sourceUi, bool $menu, bool $read): string {

		$button = $sourceUi->getCommonButton($eNotification);
		$attributes = $read ? $this->getRead($eNotification) : '';
		$titleClass = $menu ? 'notification-menu-title' : 'notification-text';

		$h = '<div class="'.$titleClass.'">'.$this->getText($eNotification).'</div>';
		$h .= '<div class="notification-common-body" '.($menu ? 'data-dropdown-keep' : '').'>'.$sourceUi->getCommonBody($eNotification).'</div>';

		if($button !== NULL) {
			$h .= '<a '.$attributes.' class="btn btn-sm btn-outline-primary notification-common-button">'.$button.'</a>';
		}

		return $h;

	}

	private function getMenuGroup(Notification $eNotificationHead): string {

		$state = self::getGroupState($eNotificationHead);

		// Un bouton et non un lien sans adresse, que Tab sauterait, et avec lui les notifications qu'il déplie.
		$h = '<button type="button" class="dropdown-item dropdown-item-group notification-menu-item '.self::getItemClass($state).'" data-dropdown-keep '.attr('onclick', 'this.classList.toggle("dropdown-item-group-open")').'>';
			$h .= $this->getIcon($eNotificationHead, $state);
			$h .= '<span class="notification-menu-text">';
				$h .= '<span class="notification-menu-title">'.$this->getGroupText($eNotificationHead).'</span>';
				$h .= '<span class="notification-menu-summary">'.$this->implode([$this->getGroupSummary($eNotificationHead), self::getMoney($eNotificationHead['amountGroup'])]).'</span>';
				$h .= $this->getMenuMeta($eNotificationHead);
			$h .= '</span>';
			$h .= '<span class="notification-menu-aside">';
				$h .= '<span class="notification-menu-when">'.$this->getWhen($eNotificationHead['createdAt']).'</span>';
				$h .= '<span class="notification-menu-toggle">';
					$h .= '<span class="dropdown-item-group-chevron">'.\Asset::icon('chevron-down').'</span>';
				$h .= '</span>';
			$h .= '</span>';
		$h .= '</button>';

		$h .= '<div class="dropdown-item-group-items">';

			foreach($eNotificationHead['cNotificationGroup'] as $eNotification) {

				$h .= '<a '.$this->getRead($eNotification).' class="dropdown-item notification-menu-child '.self::getItemClass(self::getState($eNotification)).'">';
					$h .= '<span class="notification-menu-child-name">'.$this->getActor($eNotification).'</span>';
					$amount = $eNotification['amount'];

					if($amount !== NULL) {
						$h .= '<span class="notification-menu-child-amount">'.self::getMoney($amount).'</span>';
					}

					$h .= '<span class="notification-menu-when">'.$this->getTime($eNotification['createdAt']).'</span>';
				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les réglages : un interrupteur par type, rangés par famille.
	 *
	 * @param array $settings [type => réglage], de `NotificationLib::getSettings()`, déjà rangés par
	 * famille : l'intertitre ne s'émet qu'au changement de famille.
	 */
	public function getSettings(\structure\Structure $eStructure, array $settings, array $featureOffer): string {

		// Sans l'offre, seuls se règlent les types qui restent ouverts, et l'écran fermé suit. Le constat « Aucune
		// notification à régler » serait faux : l'offre en ouvre.
		if($featureOffer !== []) {
			return $this->getSettingsTable($eStructure, $settings).$this->getLocked($eStructure, $featureOffer, $this->getLockedSettings());
		}

		if($settings === []) {

			return \main\DesignUi::getBlockEmpty(
				s("Aucune notification à régler"),
				s("Rien de ce que le site notifie aujourd'hui ne concerne cette structure.")
			);

		}

		return $this->getSettingsTable($eStructure, $settings);

	}

	private function getSettingsTable(\structure\Structure $eStructure, array $settings): string {

		if($settings === []) {
			return '';
		}

		$h = '<div class="util-table util-table-middle util-table-sections notification-settings mb-2">';

			$h .= '<div class="util-table-head">';
				$h .= '<div></div>';
				$h .= '<div>'.s("Recevoir").'</div>';
			$h .= '</div>';

			$family = NULL;

			foreach($settings as $type => $setting) {

				if($setting['family'] !== $family) {
					$family = $setting['family'];
					$h .= '<div class="util-table-title">'.$this->getFamily($family).'</div>';
				}

				$h .= $this->getSetting($eStructure, $type, $setting);

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une ligne de réglage, que la réponse du geste remplace seule : le serveur décide de l'état, le
	 * client ne fait que le montrer.
	 *
	 * Les interrupteurs de l'écran partagent un `data-lock` : le verrou anti-double-envoi de
	 * `Ajax.Query` sérialise alors deux gestes rapprochés, qui liraient et réécriraient la même liste.
	 *
	 * L'interrupteur est le geste de toutes les lignes : allumer poste `scope`, que `getSettings()` pose
	 * sur la valeur qui suit OFF quand le type est éteint (la sentinelle exige OFF en tête), et qui
	 * vaut ON pour un type binaire. La portée d'un type à choix se règle sur la ligne de son nom, à sa
	 * suite (retours du 21/09, qui ont retiré la colonne « Ventes concernées » de la planche A2) :
	 * allumée, elle ouvre un menu des autres portées, éteinte, elle montre, figée, celle que
	 * l'interrupteur rallumera. Le menu ne propose jamais OFF, l'interrupteur s'en charge.
	 */
	public function getSetting(\structure\Structure $eStructure, string $type, array $setting): string {

		$locked = $setting['locked'];
		$on = ($setting['value'] !== NotificationSetting::OFF);

		$h = '<div id="'.self::getSettingId($type).'" class="util-table-row">';

			$h .= '<div>';
				$h .= '<div>';
					$h .= $this->getTypeName($type);
					if($setting['scopes'] !== []) {
						$h .= ' '.$this->getScope($eStructure, $type, $setting, $on);
					}
				$h .= '</div>';
				// Pas util-annotation : certaines descriptions portent un lien, que .util-annotation a repeindrait
				// en gris souligné.
				$h .= '<div class="color-muted font-sm">'.$this->getTypeDescription($type, $eStructure).'</div>';
			$h .= '</div>';

			$h .= '<div class="notification-settings-switch">';
				// Un type obligatoire se dit en toutes lettres : un interrupteur allumé et grisé se lirait
				// comme une panne (planche du lot 4, direction a). Le droit passe avant, un membre qui ne
				// le tient pas voit l'interrupteur verrouillé comme partout ailleurs.
				if($setting['mandatory'] and $locked === FALSE) {
					$h .= s("Toujours");
				} else {
					$h .= \util\TextUi::switch([
						'data-ajax' => '/notification/notification:doUpdateSetting',
						'data-lock' => 'notification-settings',
						'data-optimistic' => '',
						'post-id' => $eStructure['id'],
						'post-type' => $type,
						'post-value' => $on ? NotificationSetting::OFF : $setting['scope'],
						'disabled' => $locked
					], on: $on);
				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	private function getScope(\structure\Structure $eStructure, string $type, array $setting, bool $on): string {

		$label = $this->getPackageUi($type)->getScope($setting['scope']);
		$badge = $this->getPackageUi($type)->getScopeClass($setting['scope']);

		if($on === FALSE) {
			return '<span class="btn btn-badge btn-sm btn-readonly badge badge-off '.$badge.'">'.$label.'</span>';
		}

		$h = '<a data-dropdown="bottom-start" class="btn btn-badge btn-sm badge '.$badge.' dropdown-toggle">'.$label.'</a>';

		$h .= '<div class="dropdown-list">';

			foreach($setting['scopes'] as $scope) {

				if($scope === $setting['scope']) {
					continue;
				}

				$h .= '<a data-ajax="/notification/notification:doUpdateSetting" data-lock="notification-settings" post-id="'.$eStructure['id'].'" post-type="'.$type.'" post-value="'.$scope.'" class="dropdown-item">';
					$h .= \Asset::icon('arrow-right').'  <span class="badge '.$this->getPackageUi($type)->getScopeClass($scope).'">'.$this->getPackageUi($type)->getScope($scope).'</span>';
				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	public static function getSettingId(string $type): string {
		return 'notification-setting-'.$type;
	}

	private function getFamily(string $family): string {

		return match($family) {
			NotificationSetting::PRODUCTION => s("Production"),
			NotificationSetting::COMMERCIALISATION => s("Commercialisation"),
			NotificationSetting::ACCOUNTING => s("Comptabilité"),
			NotificationSetting::STRUCTURE => s("Équipe et groupes"),
			NotificationSetting::LEARNING => s("Formations"),
			NotificationSetting::SUBSCRIPTION => s("Abonnement")
		};

	}

	/**
	 * Le `NotificationUi` du package qui émet ce type, où vivent tous les mots qui parlent de l'objet
	 * notifié.
	 *
	 * Cet écran-ci tient la mise en page et rien d'autre : il ne nomme aucun type, et un package qui
	 * en ajoute un n'a aucune raison d'ouvrir ce fichier. Même convention de résolution que les
	 * `AlertUi` (`framework/core/Fail.php`), par le segment qui précède le premier tiret du type.
	 *
	 * Rendu `object` et non un type nommé : ces classes n'ont ni ancêtre ni interface commune, c'est
	 * leur nom que la convention résout. Leur inventaire de méthodes est tenu par
	 * `test/NotificationTypeSentinel.t.php`, pas par le typage.
	 */
	private function getPackageUi(string $type): object {

		$class = '\\'.NotificationSetting::getPackage($type).'\\NotificationUi';

		return new $class();

	}

	/**
	 * Le `NotificationUi` d'une source commune, résolu par le nom du package que porte la ligne. Il
	 * tient en plus ce que seule une source commune affiche (`getCommonBody()`, `getCommonButton()`),
	 * que `test/NotificationTypeSentinel.t.php` inventorie à part des méthodes de toute paire.
	 */
	private function getSourceUi(string $source): object {

		$class = '\\'.$source.'\\NotificationUi';

		return new $class();

	}

	private function getTypeName(string $type): string {
		return $this->getPackageUi($type)->getTypeName($type);
	}

	private function getTypeDescription(string $type, \structure\Structure $eStructure): string {
		return $this->getPackageUi($type)->getTypeDescription($type, $eStructure);
	}

	public function getTitle(\structure\Structure $eStructure, int $unread, int $level = 1): string {

		return \main\DesignUi::getPageHeader(
			s("Notifications").' '.$this->getCounter($unread),
			tools: ($unread > 0)
				? '<a data-ajax="/notification/notification:doReadAll" post-id="'.$eStructure['id'].'" class="btn btn-outline-primary">'.\main\DesignUi::getGestureLabel('check2-all', s("Tout marquer comme lu")).'</a>'
				: '',
			level: $level
		);

	}

	/**
	 * @param array $days Les lignes par jour, de `NotificationLib::getDays()`
	 */
	public function getCentre(\structure\Structure $eStructure, array $days, array $featureOffer): string {

		// Sans l'offre, le centre ne lit que les types ouverts à toutes les structures, et l'écran fermé se pose sous
		// eux. Le constat « Aucune notification » annoncerait ce qui s'affichera, ce qui serait faux ici, et la durée de
		// vie ne dit rien de ce que l'affiche propose.
		if($featureOffer !== []) {
			return $this->getDays($days).$this->getLocked($eStructure, $featureOffer, $this->getLockedDays());
		}

		if($days === []) {

			return \main\DesignUi::getBlockEmpty(s("Aucune notification"), match($eStructure['type']) {
				\structure\Structure::COMMUNITY => s("L'arrivée et le départ des producteurs et des membres de l'équipe s'afficheront ici."),
				\structure\Structure::PRODUCER, \structure\Structure::SHOP, \structure\Structure::AMAP => s("Les commandes, la vie de votre structure et les échéances de comptabilité s'afficheront ici.")
			});

		}

		$h = $this->getDays($days);

		$h .= \main\DesignUi::getCallout('info', s("Les notifications s'effacent au bout de {value} jours.", NotificationSetting::DAYS), 'notification-end');

		return $h;

	}

	private function getDays(array $days): string {

		$h = '';

		foreach($days as $day => ['cNotification' => $cNotificationHead, 'unread' => $unread]) {

			$h .= '<div class="util-deck util-deck-open notification-day mb-2">';

				$h .= $this->getDayHead($day, $unread);

				$h .= '<div class="util-deck-fold">';

					foreach($cNotificationHead as $eNotificationHead) {

						if($eNotificationHead['cNotificationGroup']->count() > 1) {
							$h .= $this->getGroup($eNotificationHead);
						} else {
							$h .= $this->getRow($eNotificationHead);
						}

					}

				$h .= '</div>';

			$h .= '</div>';

		}

		return $h;

	}

	private function getDayHead(string $day, int $unread): string {

		$name = lcfirst(\util\DateUi::getDayName(date('N', strtotime($day)))).' '.\util\DateUi::textual($day, \util\DateUi::DAY_MONTH);

		[$title, $text] = match($day) {
			\Clock::date() => [s("Aujourd'hui"), $name],
			date('Y-m-d', \Clock::shift('yesterday')) => [s("Hier"), $name],
			default => [ucfirst($name), ''],
		};

		return \main\DesignUi::getDeckHeadVisual('', $title, $text, aside: $this->getCounter($unread));

	}

	private function getRow(Notification $eNotification): string {

		if($eNotification['source'] !== NULL) {
			return $this->getCommonRow($eNotification);
		}

		$state = self::getState($eNotification);

		$h = '<a '.$this->getRead($eNotification).' class="util-deck-row util-deck-row-top notification-row '.self::getRowClass($state).'">';
			$h .= $this->getIcon($eNotification, $state);
			$h .= '<span class="util-deck-row-name">';
				$h .= '<span class="notification-text">'.$this->getText($eNotification).'</span>';
				$details = $this->implode($this->getDetails($eNotification));

				if($details !== '') {
					$h .= '<span class="util-annotation notification-meta">'.$details.'</span>';
				}

			$h .= '</span>';
			$h .= '<span class="util-annotation notification-time">'.$this->getTime($eNotification['createdAt']).'</span>';
			$h .= '<span class="util-deck-arrow">'.\Asset::icon('chevron-right').'</span>';
		$h .= '</a>';

		return $h;

	}

	/**
	 * La ligne commune telle que ses destinataires la liront, pour l'aperçu de celui qui la rédige :
	 * le même rendu que le centre, sans lecture au clic, la ligne n'existant encore chez personne.
	 */
	public function getCommonPreview(Notification $eNotification): string {

		return \main\DesignUi::getDeckFold($this->getCommonRow($eNotification, read: FALSE), 'notification-common-preview');

	}

	/**
	 * La ligne d'une source commune (`NotificationLib`, en tête) se lit dans sa ligne (D8-C) : son
	 * texte entier sous le titre, puis son bouton (`getCommonContent()`).
	 */
	private function getCommonRow(Notification $eNotification, bool $read = TRUE): string {

		$state = self::getState($eNotification);
		$sourceUi = $this->getSourceUi($eNotification['source']);

		$h = '<div class="util-deck-row util-deck-row-top notification-row notification-row-common '.self::getRowClass($state).'">';
			$h .= $this->getIcon($eNotification, $state);
			$h .= '<div class="util-deck-row-name">';
				$h .= $this->getCommonContent($eNotification, $sourceUi, menu: FALSE, read: $read);
				$h .= '<div class="util-annotation notification-meta">'.$this->implode($this->getDetails($eNotification)).'</div>';
			$h .= '</div>';
			$h .= '<span class="util-annotation notification-time">'.$this->getTime($eNotification['createdAt']).'</span>';
		$h .= '</div>';

		return $h;

	}

	private function getGroup(Notification $eNotificationHead): string {

		$state = self::getGroupState($eNotificationHead);

		$h = '<div class="util-deck-slot notification-group '.self::getDeckClass($state).'">';

			// La tête ne porte aucun autre geste : un clic n'importe où sur elle, heure comprise, ouvre le
			// groupe. Elle se compose comme une ligne (`getRow()`), le chevron à la place de la flèche.
			$details = $this->implode($this->getGroupDetails($eNotificationHead));

			$h .= \main\DesignUi::getDeckHeadVisual(
				$this->getIcon($eNotificationHead, $state),
				$this->getGroupText($eNotificationHead),
				more: '<p class="notification-group-summary">'.$this->getGroupSummary($eNotificationHead).'</p>'.($details === '' ? '' : '<p class="util-annotation notification-meta">'.$details.'</p>'),
				after: '<span class="util-annotation notification-time">'.$this->getTime($eNotificationHead['createdAt']).'</span>',
				titleAttributes: ['class' => 'notification-text'],
				toggle: \main\DesignUi::getDeckToggle('util-deck-slot')
			);

			$h .= '<div class="util-deck-fold">';

				foreach($eNotificationHead['cNotificationGroup'] as $eNotification) {

					$stateChild = self::getState($eNotification);

					$h .= '<a '.$this->getRead($eNotification).' class="util-deck-row util-deck-row-top notification-row '.self::getRowClass($stateChild).'">';
						$h .= $this->getIcon($eNotification, $stateChild);
						$h .= '<span class="util-deck-row-name">';
							$h .= '<span class="notification-text">'.$this->getText($eNotification).'</span>';
							$amount = $eNotification['amount'];

							if($amount !== NULL) {
								$h .= '<span class="util-annotation notification-meta">'.self::getMoney($amount).'</span>';
							}

						$h .= '</span>';
						$h .= '<span class="util-annotation notification-time">'.$this->getTime($eNotification['createdAt']).'</span>';
						$h .= '<span class="util-deck-arrow">'.\Asset::icon('chevron-right').'</span>';
					$h .= '</a>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'état d'une ligne, dans le vocabulaire de la planche du 2026-09-21 (direction C) : arrivée
	 * depuis la dernière visite, vue mais pas encore cliquée, ou cliquée. `seenAt` précède toujours
	 * `readAt` (invariant de `NotificationLib`), donc deux comparaisons suffisent.
	 */
	private static function getState(Notification $eNotification): string {

		if($eNotification['seenAt'] === NULL) {
			return self::UNSEEN;
		}

		if($eNotification['readAt'] === NULL) {
			return self::PENDING;
		}

		return self::READ;

	}

	/**
	 * L'état d'une tête de groupe : elle est non vue dès qu'une des siennes l'est, vue mais pas
	 * cliquée quand elles sont toutes vues et qu'au moins une reste à lire, cliquée sinon. Les deux
	 * compteurs viennent de `NotificationLib::group()`, l'écran ne les calcule pas.
	 */
	private static function getGroupState(Notification $eNotificationHead): string {

		if($eNotificationHead['unseen'] > 0) {
			return self::UNSEEN;
		}

		if($eNotificationHead['unread'] > 0) {
			return self::PENDING;
		}

		return self::READ;

	}

	/** La classe d'une entrée de menu pour cet état. Une entrée cliquée n'en porte aucune. */
	private static function getItemClass(string $state): string {

		return match($state) {
			self::UNSEEN => 'dropdown-item-unread',
			self::PENDING => 'dropdown-item-pending',
			self::READ => ''
		};

	}

	/**
	 * La classe d'une ligne du centre pour cet état. Le gras sans fond s'ajoute à l'état lu du
	 * composant, qui le dépose : `util-deck-row-read` remet le poids normal, `-pending` le relève.
	 */
	private static function getRowClass(string $state): string {

		return match($state) {
			self::UNSEEN => 'util-deck-row-unread',
			self::PENDING => 'util-deck-row-read util-deck-row-pending',
			self::READ => 'util-deck-row-read'
		};

	}

	/** La classe d'une tête de groupe du centre pour cet état, sur le même partage que `getRowClass()`. */
	private static function getDeckClass(string $state): string {

		return match($state) {
			self::UNSEEN => 'util-deck-unread',
			self::PENDING => 'util-deck-read util-deck-pending',
			self::READ => 'util-deck-read'
		};

	}

	/**
	 * Un vrai lien, que Tab atteint et qu'un clic du milieu ouvre dans un onglet, vers `notification:open`, qui marque
	 * la notification lue et mène à sa cible. La source voyage avec l'id : une ligne d'une source commune et une
	 * notification de la base de la structure peuvent porter le même.
	 */
	private function getRead(Notification $eNotification): string {

		$url = '/notification/notification:open?id='.$eNotification['eStructure']['id'].'&notification='.$eNotification['id'];

		if($eNotification['source'] !== NULL) {
			$url .= '&source='.$eNotification['source'];
		}

		return 'href="'.encode($url).'"';

	}

	private function getIcon(Notification $eNotification, string $state): string {

		[$classes, $svg] = $this->getPackageUi($eNotification['type'])->getIcon($eNotification);

		$dot = ($state === self::UNSEEN) ? ' util-icon-dot' : '';

		return '<span class="util-icon util-icon-sm '.$classes.$dot.'">'.$svg.'</span>';

	}

	/**
	 * La structure qui reçoit la notification, et le rôle qu'y tient le lecteur : une même personne
	 * reçoit dans un même centre ce que lui envoient sa structure et ses groupes.
	 */
	/**
	 * La méta d'une ligne du menu : ce que la ligne annonce quand la journée en porte plusieurs
	 * (`groupName`, posé par `NotificationLib::group()`). Le menu n'a pas la place de la méta du
	 * centre, mais sans ce nom deux boutiques qui livrent le même jour y donnent deux lignes au texte
	 * identique. Rien sinon : la cloche ne montre que la structure où elle est posée.
	 */
	private function getMenuMeta(Notification $eNotificationHead): string {

		if($eNotificationHead['groupName'] === NULL) {
			return '';
		}

		return '<span class="notification-menu-meta">'.encode($eNotificationHead['groupName']).'</span>';

	}

	private function getText(Notification $eNotification): string {
		return $this->getPackageUi($eNotification['type'])->getText($eNotification);
	}

	private function getGroupText(Notification $eNotificationHead): string {
		return $this->getPackageUi($eNotificationHead['type'])->getGroupText($eNotificationHead);
	}

	/**
	 * Les trois premiers noms du groupe, et le compte des autres.
	 */
	private function getGroupSummary(Notification $eNotificationHead): string {

		$names = [];

		foreach($eNotificationHead['cNotificationGroup'] as $eNotification) {
			$names[] = $this->getActor($eNotification);
		}

		// Un même acteur revient sur plusieurs lignes d'un groupe (deux commandes d'un client, deux
		// entretiens d'un matériel) : le résumé le nomme une fois, et « autres » compte des noms.
		$names = array_values(array_unique($names));

		$others = count($names) - 3;

		if($others > 0) {
			return p("{names} et {value} autre", "{names} et {value} autres", $others, ['names' => implode(', ', array_slice($names, 0, 3))]);
		} else {
			return implode(', ', $names);
		}

	}

	private function getActor(Notification $eNotification): string {
		return $this->getPackageUi($eNotification['type'])->getActor($eNotification);
	}

	/**
	 * Un montant, ou rien du tout quand il est inconnu : un groupe sans aucune ligne chiffrée n'a pas
	 * de total, et un zéro serait faux. Publique parce que les `NotificationUi` des packages
	 * l'emploient : la règle ne vaut la peine d'être écrite qu'une fois.
	 */
	public static function getMoney(?float $amount): ?string {

		if($amount === NULL) {
			return NULL;
		}

		return \util\TextUi::money($amount);

	}

	/**
	 * Joint les morceaux d'une méta par le point médian, en sautant ceux qui manquent (un montant
	 * inconnu).
	 */
	private function implode(array $parts): string {
		return implode(' · ', array_filter($parts, fn(?string $part) => $part !== NULL));
	}

	/**
	 * La méta d'une ligne du centre, que chaque package compose : la boutique et le montant d'une commande.
	 */
	private function getDetails(Notification $eNotification): array {
		return $this->getPackageUi($eNotification['type'])->getDetails($eNotification);
	}

	private function getGroupDetails(Notification $eNotificationHead): array {
		return $this->getPackageUi($eNotificationHead['type'])->getGroupDetails($eNotificationHead);
	}

	private function getTime(string $datetime): string {

		[$hours, $minutes] = explode(':', substr($datetime, 11, 5));

		return s("{hours}&nbsp;h&nbsp;{minutes}", ['hours' => $hours, 'minutes' => $minutes]);

	}

	/**
	 * L'heure dans le menu, qui n'a pas d'intertitre par jour : l'heure le jour même, « hier » la
	 * veille, la date au-delà.
	 */
	private function getWhen(string $datetime): string {

		$day = substr($datetime, 0, 10);

		if($day === \Clock::date()) {
			return $this->getTime($datetime);
		} else if($day === date('Y-m-d', \Clock::shift('yesterday'))) {
			return s("hier");
		} else {
			return \util\DateUi::numeric($day, \util\DateUi::DAY_MONTH);
		}

	}

}
?>
