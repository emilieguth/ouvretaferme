<?php
namespace amap;

class StartUi {

	public function __construct() {
		\Asset::css('amap', 'start.css');
	}

	/**
	 * Le bloc de la mise en route sur le tableau de bord : une pastille par étape sur un trait, et à
	 * côté le deck de l'étape. Seule l'étape qui s'ouvre (`StartLib::getOpen()`) se montre dépliée ;
	 * les autres se replient sur leur phrase, ou sur leur état quand elles sont faites, remises ou en
	 * attente, et le chevron les rouvre (décidé le 2026-11-23). Une étape à faire porte les champs de
	 * la route qui la fait, une étape faite ses rangées, qui mènent à l'écran qui la gère. Rien ne teint
	 * le deck d'une étape faite, la coche de sa pastille suffit.
	 *
	 * Chaque formulaire poste à la route de son module, qui recharge le tableau de bord : une date ou
	 * une invitation fait paraître la bande et le bloc des invitations, que seul le chargement de la
	 * page place. Seul « Plus tard » répond sur le bloc.
	 *
	 * @param array{counts: array, done: array, distributionsReady: bool, postponed: string[], open: ?string, roleAdmin: int, roleProducer: int, collection: ?array, websiteName: ?string} $start `StartLib::getByAmap()`
	 */
	public function getProcedure(\structure\Structure $eStructure, array $start): string {

		$counts = $start['counts'];

		$stepItems = '';

		foreach($start['done'] as $key => $isDone) {

			$isPostponed = ($isDone === FALSE and in_array($key, $start['postponed'], TRUE));

			// « Plus tard » ne se propose que sur une étape qui reste à faire et que rien n'a encore remise.
			$postpone = ($isDone or $isPostponed) ? NULL : $key;

			[$fold, $summary] = match($key) {
				'place' => $this->getPlaceStep($eStructure, $counts, $isDone),
				'distributions' => $this->getDistributionsStep($eStructure, $counts, $isDone, $start['distributionsReady'], $start['collection']),
				'admin' => $this->getAdminsStep($eStructure, $counts, $isDone, new \structure\Role(['id' => $start['roleAdmin']]), $postpone),
				'website' => $this->getWebsiteStep($eStructure, $counts, $isDone, $start['websiteName'], $postpone),
				'producer' => $this->getProducersStep($eStructure, $counts, $isDone, new \structure\Role(['id' => $start['roleProducer']])),
				'customer' => $this->getCustomersStep($eStructure, $counts, $isDone),
			};

			if($isPostponed) {
				$summary = '<span class="badge badge-off">'.s("Plus tard").'</span>';
			}

			// Le bouton « Ajouter depuis mes clients » ajoute une voie à l'étape des adhérents, que son aide nomme.
			$help = ($key === 'customer' and CustomerLinkUi::hasButton($eStructure)) ? s("Un par un, par un fichier CSV, ou parmi vos clients.") : NULL;

			$stepItems .= $this->getStep($key, $isDone, ($key === $start['open']), $fold, help: $help, summary: $summary);

		}

		$h = \main\DesignUi::getProcedure($stepItems, 'icon', class: 'mb-0');

		return $h;

	}

	/**
	 * Le pli d'une étape à faire : ses champs, puis les gestes qui les envoient.
	 */
	protected static function getContent(string $content): string {
		return '<div class="util-deck-content">'.$content.'</div>';
	}

	/** @return array{0: string, 1: ?string} le pli de l'étape et son état replié */
	protected function getPlaceStep(\structure\Structure $eStructure, array $counts, bool $isDone): array {

		if($isDone) {
			return [$this->getPlace($eStructure, $counts), self::getPlaceText($counts)];
		}

		return [self::getContent(new \shop\PointUi()->getCreateForm($eStructure, \shop\Point::PLACE, NULL, s("Ajouter le point de retrait"), '')), NULL];

	}

	/**
	 * Les dates se posent dans l'étape quand rien ne leur manque (`$collection`, `StartLib::getByAmap()`).
	 * Sinon la rangée dit ce qui manque, sans formulaire : une action dont la précondition manque ne
	 * s'ouvre pas.
	 *
	 * @return array{0: string, 1: ?string}
	 */
	protected function getDistributionsStep(\structure\Structure $eStructure, array $counts, bool $isDone, bool $isReady, ?array $collection): array {

		if($isDone) {
			return [$this->getDistributions($eStructure, $counts, $isReady), p("{value} distribution posée", "{value} distributions posées", $counts['distributions'])];
		}

		if($collection === NULL) {
			return [$this->getDistributions($eStructure, $counts, $isReady), NULL];
		}

		$form = new DistributionUi()->getCollectionForm(
			$eStructure,
			$collection['calendar'],
			$collection['weekday'],
			$collection['point'],
			$collection['orderEndWeekday'],
			$collection['orderEndDays'],
			$collection['orderEndTime'],
			$collection['window'],
			$collection['producers']
		);

		return [self::getContent($form), NULL];

	}

	/** @return array{0: string, 1: ?string} */
	protected function getAdminsStep(\structure\Structure $eStructure, array $counts, bool $isDone, \structure\Role $eRoleAdmin, ?string $postpone): array {

		if($isDone) {
			return [$this->getAdmins($eStructure, $counts, $eRoleAdmin), self::getAdminsText($counts)];
		}

		return [self::getContent(new \structure\InviteUi()->getCollectionForm($eStructure, $eRoleAdmin, 'admin', self::getPostpone($eStructure, $postpone))), NULL];

	}

	/**
	 * Un site hors ligne existe : il ne se démarre pas une seconde fois, sa rangée mène à l'écran qui
	 * le remet en ligne.
	 *
	 * @return array{0: string, 1: ?string}
	 */
	protected function getWebsiteStep(\structure\Structure $eStructure, array $counts, bool $isDone, ?string $websiteName, ?string $postpone): array {

		if($isDone) {
			return [$this->getWebsite($eStructure, $counts, TRUE), s("En ligne")];
		}

		if($counts['website'] !== NULL) {

			$fold = $this->getWebsite($eStructure, $counts, FALSE);

			if($postpone !== NULL) {
				$fold .= self::getContent('<div class="flex-buttons">'.self::getPostpone($eStructure, $postpone).'</div>');
			}

			return [$fold, NULL];

		}

		return [self::getContent(new \website\ManageUi()->getCreateForm($eStructure, $websiteName, self::getPostpone($eStructure, $postpone))), NULL];

	}

	/**
	 * Des producteurs invités dont aucun n'a encore accepté : l'étape attend, repliée sur ses
	 * invitations (`StartLib::getOpen()`), et son pli garde les rangées qui mènent aux producteurs.
	 *
	 * @return array{0: string, 1: ?string}
	 */
	protected function getProducersStep(\structure\Structure $eStructure, array $counts, bool $isDone, \structure\Role $eRoleProducer): array {

		if($isDone) {
			return [$this->getProducers($eStructure, $counts), self::getProducersText($counts)];
		}

		if($counts['invitesProducer'] !== []) {
			return [$this->getProducers($eStructure, $counts), self::getInvites($counts['invitesProducer'])];
		}

		return [self::getContent(new \structure\InviteUi()->getCollectionForm($eStructure, $eRoleProducer, 'producer', '')), NULL];

	}

	/** @return array{0: string, 1: ?string} */
	protected function getCustomersStep(\structure\Structure $eStructure, array $counts, bool $isDone): array {

		if($isDone) {
			return [$this->getCustomers($eStructure, $counts), self::getCustomersText($counts)];
		}

		$buttons = '<div class="flex-buttons">';
			$buttons .= '<a href="'.CustomerUi::urlCreate($eStructure).'" class="btn btn-outline-primary">'.s("Ajouter un adhérent").'</a>';
			$buttons .= CustomerLinkUi::getButton($eStructure, 'btn btn-outline-primary');
			$buttons .= '<a href="/selling/csv:importCustomers?id='.$eStructure['id'].'" class="btn btn-primary">'.s("Importer des adhérents").'</a>';
		$buttons .= '</div>';

		return [self::getContent($buttons), NULL];

	}

	/**
	 * Où en est le producteur dans une AMAP qu'il démarre (décidé le 2026-11-20), que la carte de
	 * l'AMAP dit dans sa bande sur la liste de ses AMAP (`ListUi::getList()`) tant que son contrat n'est
	 * pas publié : ses dates tant qu'il n'en tient aucune, puis son contrat (`StartLib::fillByProducers()`).
	 * Les gestes sont sur l'écran de l'AMAP, « Choisir mes dates » sous ses distributions, le contrat
	 * dans l'onglet Contrats.
	 */
	public static function getProducerState(Producer $eProducer): string {

		$eProducer->expects(['start']);

		return $eProducer['start']['done']['held']
			? self::getProducerContractState($eProducer)
			: self::getProducerHeldState($eProducer);

	}

	/** Les dates se choisissent parmi les distributions à venir de l'AMAP (`distributionsDesignable`), et rien tant qu'elle n'en a pas posé. */
	protected static function getProducerHeldState(Producer $eProducer): string {

		$eProducer->expects(['distributionsDesignable']);

		if($eProducer['distributionsDesignable'] === 0) {
			return s("Aucune distribution à venir");
		}

		return s("Vous ne livrez aucune des distributions à venir");

	}

	/** Le contrat attend sa publication : aucun encore, ou son dernier brouillon. */
	protected static function getProducerContractState(Producer $eProducer): string {

		$eContract = $eProducer['start']['eContract'];

		if($eContract->empty()) {
			return s("Aucun contrat");
		}

		return s("{value}, en brouillon, à publier", encode($eContract['name']));

	}

	/** Les points de retrait actifs : le premier se crée, les suivants se gèrent avec lui. */
	protected function getPlace(\structure\Structure $eStructure, array $counts): string {

		$points = $counts['points'] > 0
			? self::getPlaceText($counts)
			: s("Aucun point de retrait");

		$urlPoint = $counts['points'] > 0
			? '/shop/point:manage?structure='.$eStructure['id']
			: DistributionUi::urlCreatePoint($eStructure);

		$labelPoint = $counts['points'] > 0
			? s("Gérer les points de retrait")
			: s("Ajouter un point de retrait");

		return self::getRow(s("Points de retrait"), $points, $urlPoint, [$labelPoint => $urlPoint], $counts['points'] > 0);

	}

	protected static function getPlaceText(array $counts): string {
		return p("{value} point de retrait actif", "{value} points de retrait actifs", $counts['points']);
	}

	/**
	 * Les distributions posées. Le jour de distribution se choisit à la création de l'AMAP et la
	 * fenêtre de commande y reçoit sa valeur par défaut (décidé le 2026-11-22), donc l'étape ne leur
	 * donne pas de rangée. Les dates ne se posent qu'avec un point de retrait, et la rangée reste sans
	 * lien ni bouton avant : une action dont la précondition manque ne s'ouvre pas.
	 *
	 * Ce que la pose des dates attend se lit sur `seasonMissing`, que `DistributionLib` rend pour cet
	 * écran comme pour celui des distributions. Une AMAP créée sans jour, avant que sa création le
	 * demande, lit sur la rangée le manque et son geste dans les mots de l'écran des distributions
	 * (`DistributionUi::getCollectionMissingWording()`). La rangée se coche sur `StartLib::isDistributionsReady()`.
	 */
	protected function getDistributions(\structure\Structure $eStructure, array $counts, bool $isReady): string {

		$missing = $counts['seasonMissing'];

		if($missing === Distribution::MISSING_POINT) {
			$text = s("Attend le point de retrait");
			$url = NULL;
			$buttons = [];
		} else if($missing !== NULL) {
			$wording = DistributionUi::getCollectionMissingWording($eStructure, $missing, $counts['distributions'] > 0);
			$text = $wording['reason'];
			$url = $wording['url'];
			$buttons = [$wording['button'] => $wording['url']];
		} else if($counts['distributions'] > 0) {
			$text = p("{value} distribution posée", "{value} distributions posées", $counts['distributions']);
			$url = \structure\StructureUi::urlAmapDistributions($eStructure);
			$buttons = [s("Voir les distributions") => $url];
		} else {
			$text = s("Aucune distribution");
			$url = DistributionUi::urlCreateCollection($eStructure);
			$buttons = [s("Poser les dates") => $url];
		}

		return self::getRow(
			s("Distributions"),
			$text,
			$url,
			$buttons,
			$isReady
		);

	}

	protected function getProducers(\structure\Structure $eStructure, array $counts): string {

		$text = $counts['producers'] > 0
			? self::getProducersText($counts)
			: s("Aucun producteur");

		$rows = self::getRow(s("Producteurs"), $text, \structure\StructureUi::urlAmapProducers($eStructure), [s("Gérer les producteurs") => \structure\StructureUi::urlAmapProducers($eStructure)], $counts['producers'] > 0);

		// Une invitation qui attend n'est pas une chose faite : la rangée ne prend jamais le fond vert.
		if($counts['invitesProducer'] !== []) {
			$rows .= self::getRow(s("Invitations"), self::getInvites($counts['invitesProducer']), ProducerUi::urlInvites($eStructure), [], FALSE);
		}

		return $rows;

	}

	protected static function getProducersText(array $counts): string {
		return p("{value} producteur actif", "{value} producteurs actifs", $counts['producers']);
	}

	/**
	 * La pastille des invitations en attente, puis à qui elles sont parties (décidé le 2026-11-23). Une
	 * invitation par lien n'a pas d'adresse : elle compte, sans nom.
	 */
	protected static function getInvites(array $invites): string {

		$emails = array_map(encode(...), array_filter(array_column($invites, 'email')));

		return self::getWaiting(count($invites)).' '.(($emails === []) ? s("par lien") : implode(', ', $emails));

	}

	protected static function getWaiting(int $invites): string {
		return '<span class="badge badge-info badge-dot">'.p("{value} invitation en attente", "{value} invitations en attente", $invites).'</span>';
	}

	protected function getAdmins(\structure\Structure $eStructure, array $counts, \structure\Role $eRoleAdmin): string {

		return self::getRow(
			s("Administrateurs"),
			self::getAdminsText($counts),
			\structure\InviteUi::urlCreateMember($eStructure, $eRoleAdmin),
			[s("Inviter un administrateur") => \structure\InviteUi::urlCreateMember($eStructure, $eRoleAdmin)],
			($counts['admins'] > 1 or $counts['adminInvites'] > 0)
		);

	}

	protected static function getAdminsText(array $counts): string {

		$text = $counts['admins'] > 1
			? p("{value} administrateur", "{value} administrateurs", $counts['admins'])
			: s("Un seul administrateur");

		if($counts['adminInvites'] > 0) {
			$text .= ' '.self::getWaiting($counts['adminInvites']);
		}

		return $text;

	}

	protected function getCustomers(\structure\Structure $eStructure, array $counts): string {

		return self::getRow(s("Adhérents"), self::getCustomersText($counts), \structure\StructureUi::urlAmapCustomers($eStructure), [
			s("Gérer les adhérents") => \structure\StructureUi::urlAmapCustomers($eStructure),
			s("Importer des adhérents") => '/selling/csv:importCustomers?id='.$eStructure['id'],
		], $counts['customers'] > 0);

	}

	protected static function getCustomersText(array $counts): string {
		return p("{value} adhérent actif", "{value} adhérents actifs", $counts['customers']);
	}

	protected function getWebsite(\structure\Structure $eStructure, array $counts, bool $isDone): string {

		// Le site se construit avec les pages de communication, que circuitscourts.fr sert au bureau
		// (`StructureAmapUi::getGroupPageUrl()`).
		$url = \structure\StructureUi::urlCommunicationsWebsite($eStructure);

		[$text, $button] = match($counts['website']) {
			NULL => [s("Aucun site"), s("Démarrer le site")],
			\reference\WebsiteDomain::ACTIVE => [s("En ligne"), s("Gérer le site")],
			\reference\WebsiteDomain::INACTIVE => [s("Hors ligne"), s("Gérer le site")],
		};

		return self::getRow(s("Site internet"), $text, $url, [$button => $url], $isDone);

	}

	/**
	 * « Plus tard » replie l'étape sans la faire (`Configuration::START_POSTPONABLE`), second geste à
	 * côté de celui qui envoie. La réponse rend le bloc, qui revient avec l'étape repliée, ou part quand
	 * plus rien n'y reste à faire.
	 */
	protected static function getPostpone(\structure\Structure $eStructure, ?string $step): string {

		if($step === NULL) {
			return '';
		}

		return '<a data-ajax="/amap/dashboard:doPostponeStart" post-amap="'.$eStructure['id'].'" post-step="'.$step.'" class="btn btn-outline-primary">'.s("Plus tard").'</a>';

	}

	/**
	 * L'icône, le titre et la ligne d'une étape.
	 */
	protected static function getHead(string $key): array {

		return match($key) {
			'place' => ['geo-alt', s("Le lieu"), s("Où les adhérents retirent leurs produits.")],
			'distributions' => ['calendar3', s("Les prochaines distributions"), s("Les dates de retrait des produits.")],
			'producer' => ['basket', s("Les producteurs"), s("Chacun ouvre ses contrats depuis son espace.")],
			'admin' => ['person-gear', s("Le bureau"), s("Ils ont les mêmes droits que vous.")],
			'customer' => ['people', s("Les adhérents"), s("Un par un, ou par un fichier CSV.")],
			'website' => ['globe', s("Le site de l'AMAP"), s("L'adhésion et les contrats ouverts, en ligne.")],
		};

	}

	/**
	 * La pastille de l'étape, puis son deck. La pastille passe en premier enfant, à la place du numéro
	 * de `util-procedure` (`util-procedure-icon`), et dit seule si l'étape est faite. `$help` remplace
	 * la ligne de `getHead()` quand l'étape la complète d'un compte. `$summary` est l'état d'une étape
	 * faite, remise ou en attente, qui prend la place de la ligne (décidé le 2026-11-23) et se cache
	 * quand le pli s'ouvre.
	 */
	protected function getStep(string $key, bool $isDone, bool $isOpen, string $rows, ?string $help = NULL, ?string $summary = NULL): string {

		[$icon, $title, $helpDefault] = self::getHead($key);
		$help ??= $helpDefault;

		$mark = '<div class="util-icon util-icon-round '.($isDone ? 'util-icon-active' : 'util-icon-muted').'">'.\Asset::icon($isDone ? 'check-lg' : $icon).'</div>';

		$h = '<div class="util-deck'.($isOpen ? ' util-deck-open' : '').'">';

			$h .= \main\DesignUi::getDeckHeadVisual(
				'',
				$title,
				more: ($summary === NULL)
					? '<div class="util-annotation">'.$help.'</div>'
					: '<p class="util-deck-summary">'.$summary.'</p>',
				heading: TRUE,
				titleAttributes: ['class' => 'amap-start-title'],
				toggle: \main\DesignUi::getDeckToggle()
			);

			$h .= '<div class="util-deck-fold">'.$rows.'</div>';

		$h .= '</div>';

		$h = \main\DesignUi::getProcedureStep($h, icon: $mark);

		return $h;

	}

	/**
	 * Le nom reste dans le texte de la rangée : enfant direct, `util-deck-row-name` prend la place
	 * (`flex: 1`, base nulle) et se réduit à rien à 360 px à côté d'un état et d'un bouton.
	 *
	 * `$url` est ce que le nom ouvre, `$buttons` ce que la rangée propose de faire : les deux sont
	 * séparés parce qu'ils ne disent pas la même chose. Une rangée qui attend qu'une autre soit faite
	 * n'a ni l'un ni l'autre, et son état passe en atténué. Déduire le lien du premier bouton rendrait
	 * un `<a>` sans destination sur cette rangée-là.
	 */
	protected static function getRow(string $title, string $text, ?string $url, array $buttons, bool $isDone): string {

		$name = '<span>';
			$name .= ($url === NULL)
				? '<span class="util-deck-row-name"><b>'.$title.'</b></span> '
				: '<a href="'.$url.'" class="util-deck-row-name"><b>'.$title.'</b></a> ';
			if($isDone) {
				$name .= '<span>'.\Asset::icon('check-lg').' '.$text.'</span>';
			} else if($url === NULL) {
				$name .= '<span class="color-muted">'.$text.'</span>';
			} else {
				$name .= '<span>'.$text.'</span>';
			}
		$name .= '</span>';

		$gestures = '';

		if($buttons !== []) {

			$gestures .= '<span class="flex-buttons">';
				foreach($buttons as $label => $urlButton) {
					$gestures .= '<a href="'.$urlButton.'" class="btn btn-outline-primary btn-sm">'.$label.'</a>';
				}
			$gestures .= '</span>';

		}

		return \main\DesignUi::getActionBar($name, $gestures, 'util-deck-row'.($isDone ? ' util-deck-row-state util-deck-accent-success' : ''));

	}

}
?>
