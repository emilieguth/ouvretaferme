<?php
namespace amap;

/**
 * L'intérieur des cartes de l'AMAP sur l'accueil de sa structure.
 *
 * Le cadre, le titre, l'icône de l'univers et le geste de pied sont au socle
 * (`base/dashboard/ui/Dashboard.u.php`). Tout ce qui suit se compose des `util-rows`,
 * `util-figure*`, `util-carousel` et `util-deck` du système de design. La mise en route se rend par `StartUi`, sur la
 * pastille à icône de `util-procedure-icon`.
 */
class DashboardUi {

	public function getTitle(string $name): string {

		return match($name) {
			'amap-places' => s("Places libérées"),
			'amap-requests' => s("Demandes d'adhésion"),
			'amap-archive' => s("Contrats finis à archiver"),
			'amap-distributions' => s("Prochaines distributions"),
			'amap-duties' => s("Permanences"),
			'amap-memberships' => s("Cotisations"),
			'amap-changes' => s("Changements de produit"),
			'amap-invites' => s("Invitations en attente"),
			'amap-start' => s("Mise en route de l'AMAP"),
			'amap-without-dates' => s("Producteurs sans date"),
			'amap-legal' => s("Informations légales à compléter")
		};

	}

	public function getUrlLabel(string $name): string {

		return match($name) {
			'amap-places' => s("Producteurs"),
			'amap-requests' => s("Demandes"),
			'amap-archive' => s("Producteurs"),
			'amap-distributions' => s("Distributions"),
			'amap-duties' => s("Permanences"),
			'amap-memberships' => s("Cotisations"),
			'amap-changes' => s("Adhérents"),
			'amap-invites' => s("Invitations"),
			'amap-start' => s("Découvrir les fonctionnalités de l'AMAP"),
			'amap-without-dates' => s("Producteurs"),
			'amap-legal' => s("Compléter")
		};

	}

	public function render(string $name, \structure\Structure $eStructure, array $values): string {

		return match($name) {
			'amap-places' => $this->getPlaces($eStructure, $values),
			'amap-requests' => $this->getRequests($eStructure, $values),
			'amap-archive' => $this->getContractsToArchive($values),
			'amap-distributions' => $this->getDistributions($eStructure, $values),
			'amap-duties' => $this->getDuties($eStructure, $values),
			'amap-memberships' => $this->getMemberships($values),
			'amap-changes' => $this->getChanges($eStructure, $values),
			'amap-invites' => $this->getInvites($values),
			'amap-start' => new StartUi()->getProcedure($eStructure, $values),
			'amap-without-dates' => $this->getProducersWithoutDates($eStructure, $values),
			'amap-legal' => $this->getLegal($values),
			'amap-shortcut' => s("AMAP")
		};

	}

	/**
	 * La tête du tableau de bord d'une AMAP qui a des distributions à venir : la bande d'accueil, à la
	 * teinte de l'AMAP (`amap-dashboard-hero`, `dashboard.css`), qui dit ce qui est souscrit
	 * (`DashboardLib::getFigures()`). La bande est celle des pages publiques (`DesignUi::getPageHero()`),
	 * et cet écran l'exception que la règle nomme : ces chiffres sont ce que le bureau vient suivre ici,
	 * et la tête ordinaire d'un écran de structure n'a pas de place pour eux.
	 *
	 * Un chiffre nul se tait, et la carte avec eux quand aucun ne reste.
	 *
	 * La droite de la bande est aux chiffres, et la pastille d'aide, qu'une tête ordinaire range à
	 * droite avec les gestes de l'écran, se colle au titre, comme dans un panneau.
	 */
	public function getHero(array $figures, bool $help = FALSE): string {

		$h = '<div class="amap-dashboard-hero util-brand-scope">';
			$h .= \main\DesignUi::getPageHero(
				HelpUi::getTitle(s("Tableau de bord"), 'dashboard', $help),
				icon: 'calendar-week',
				aside: $this->getFigures($figures)
			);
		$h .= '</div>';

		return $h;

	}

	/** Les chiffres de la tête en carte, ou la chaîne vide quand aucun ne reste. */
	public function getFigures(array $figures): string {

		$items = [];

		if($figures['producers'] > 0) {
			$items[] = \main\DesignUi::getFiguresLineItem((string)$figures['producers'], p("producteur", "producteurs", $figures['producers']));
		}

		if($figures['customers'] > 0) {
			$items[] = \main\DesignUi::getFiguresLineItem((string)$figures['customers'], p("adhérent a souscrit", "adhérents ont souscrit", $figures['customers']));
		}

		if($figures['subscriptions'] > 0) {
			$items[] = \main\DesignUi::getFiguresLineItem((string)$figures['subscriptions'], p("souscription", "souscriptions", $figures['subscriptions']));
		}

		return ($items === []) ? '' : \main\DesignUi::getFiguresLine($items, layout: 'card');

	}

	/**
	 * Une ligne par producteur qui ne livre aucune des distributions à venir, ce que le titre dit pour
	 * toutes : son médaillon et son nom vers sa fiche, puis « Choisir ses dates », le panneau de sa
	 * fiche. L'enregistrement recharge l'accueil (`origin=dashboard`), d'où le producteur servi s'en va.
	 */
	private function getProducersWithoutDates(\structure\Structure $eStructure, array $values): string {

		$rows = '';

		foreach($values as $producer) {

			$eProducer = new Producer(['id' => $producer['id'], 'amap' => $eStructure, 'producer' => new \structure\Structure($producer['producer'])]);

			$cells = '<div>';
				$cells .= '<div>'.ProducerUi::getSheetVignette($eProducer, TRUE).'</div>';
				$cells .= '<div class="mt-1">';
					$cells .= '<a href="'.DistributionUi::urlUpdateHolder($eProducer).'&origin=dashboard" class="btn btn-sm btn-amap-light">'.\Asset::icon('calendar-check').' '.s("Choisir ses dates").'</a>';
				$cells .= '</div>';
			$cells .= '</div>';

			$rows .= \main\DesignUi::getRow('div', $cells);

		}

		return \main\DesignUi::getRows($rows);

	}

	/**
	 * Une ligne par contrat fini et pas archivé : son nom, son producteur, le jour où il a fini, et
	 * « Archiver », qui ouvre le panneau où se lit ce qui reste ouvert. Le geste passe sous le texte,
	 * comme sur les places libérées.
	 */
	private function getContractsToArchive(array $values): string {

		$rows = '';

		foreach($values as $contract) {

			$cells = '<div>';
				$cells .= '<div><b>'.encode($contract['name']).'</b></div>';
				$cells .= '<div class="util-annotation">'.s("{producer}, fini le {date}", [
					'producer' => encode($contract['producerName']),
					'date' => \util\DateUi::numeric($contract['endAt'], \util\DateUi::DATE)
				]).'</div>';
				$cells .= '<div class="mt-1">';
					$cells .= '<a href="'.ContractUi::urlArchive(new Contract(['id' => $contract['id']]), Contract::AMAP).'" class="btn btn-sm btn-amap-light">'.\Asset::icon('archive').' '.s("Archiver").'</a>';
				$cells .= '</div>';
			$cells .= '</div>';

			$rows .= \main\DesignUi::getRow('div', $cells);

		}

		return \main\DesignUi::getRows($rows);

	}

	/**
	 * Une ligne par demande en attente : le foyer, le jour de sa demande, les autres demandes du même
	 * foyer probable, puis les deux réponses de l'écran des demandes, chacune dans son panneau. Le geste
	 * passe sous le texte, comme sur les places libérées, pour que le nom garde la largeur de la colonne.
	 */
	private function getRequests(\structure\Structure $eStructure, array $values): string {

		$rows = '';

		foreach($values['requests'] as $request) {

			$eMembershipRequest = new MembershipRequest(['id' => $request['id']]);

			$cells = '<div>';
				$cells .= '<div><b>'.encode($request['name']).'</b></div>';
				$cells .= '<div class="util-annotation">'.s("Demande reçue le {value}", \util\DateUi::numeric($request['createdAt'], \util\DateUi::DATE)).'</div>';
				$cells .= MembershipRequestUi::getHouseholdLines(
					self::getHouseholdNames($request['household']),
					self::getHouseholdNames($request['sameName']),
					self::getHouseholdNames($request['sameAddress'])
				);
				$cells .= '<div class="mt-1">';
					$cells .= '<a data-ajax="'.MembershipRequestUi::urlAccept($eMembershipRequest, 'dashboard').'" data-ajax-method="get" class="btn btn-sm btn-amap-light">'.\Asset::icon('check-lg').' '.s("Accepter").'</a> ';
					$cells .= '<a data-ajax="'.MembershipRequestUi::urlRefuse($eMembershipRequest, 'dashboard').'" data-ajax-method="get" class="btn btn-sm btn-amap-light">'.s("Refuser").'</a>';
				$cells .= '</div>';
			$cells .= '</div>';

			$rows .= \main\DesignUi::getRow('div', $cells);

		}

		if($values['others'] > 0) {
			$rows .= \dashboard\DashboardUi::getOthers($eStructure, 'amap-requests', p("{value} autre demande", "{value} autres demandes", $values['others']));
		}

		return \main\DesignUi::getRows($rows);

	}

	/**
	 * Les noms reçus en scalaires (`DashboardLib::getHousehold()`), écrits comme sur l'écran des demandes.
	 *
	 * @return string[]
	 */
	private static function getHouseholdNames(array $household): array {

		return array_map(fn(array $member) => MembershipRequestUi::getHouseholdName($member['name'], $member['customer'], $member['active']), $household);

	}

	/**
	 * Une ligne par contrat qui a une place libre et une liste, ou une place proposée qui attend sa
	 * réponse. Le geste mène à l'onglet de la liste, où le bureau choisit à qui proposer la place.
	 * Quand plus personne n'attend sans offre, la place libre se dit seule et le geste mène au contrat.
	 *
	 * Le geste passe sous la phrase et non à sa droite : dans la colonne de l'accueil, large de 254 px
	 * à 575 px de fenêtre, le bouton en laissait 64 au nom du contrat, qui se lisait mot par mot.
	 */
	private function getPlaces(\structure\Structure $eStructure, array $values): string {

		$rows = '';

		foreach($values as $contract) {

			$eContract = new Contract([
				'id' => $contract['id'],
				'producer' => new Producer(['id' => $contract['producer'], 'amap' => $eStructure])
			]);

			$details = [
				($contract['placeFreeFrom'] === NULL)
					? p("{value} distribution à venir.", "{value} distributions à venir.", $contract['distributions'])
					: p("{value} distribution à partir du {date}.", "{value} distributions à partir du {date}.", $contract['distributions'], ['date' => ContractWaitingUi::getDay($contract['placeFreeFrom'])])
			];

			if($contract['listed'] > 0) {
				$details[] = p("{value} personne en liste d'attente.", "{value} personnes en liste d'attente.", $contract['listed']);
			} else if($contract['placesLeft'] > 0) {
				$details[] = p("{value} place libre, personne d'autre n'attend.", "{value} places libres, personne d'autre n'attend.", $contract['placesLeft']);
			}

			foreach($contract['offers'] as $offer) {
				$details[] = s("Place proposée à {name} jusqu'au {date}.", [
					'name' => encode($offer['name']),
					'date' => ContractWaitingUi::getDay($offer['offeredUntil'])
				]);
			}

			if($contract['placesLeft'] > 0) {
				$title = p("Une place libérée sur {contract}", "{value} places libérées sur {contract}", $contract['placesLeft'], ['contract' => encode($contract['name'])]);
			} else {
				$title = s("Une place proposée sur {contract}", ['contract' => encode($contract['name'])]);
			}

			$cells = '<div>';
				$cells .= '<div><b>'.$title.'</b></div>';
				$cells .= '<div class="util-annotation">'.implode(' ', $details).'</div>';
				if($contract['placesLeft'] > 0 and $contract['listed'] > 0) {
					$cells .= '<a href="'.ContractUi::urlContract($eStructure, $eContract, 'attente').'" class="btn btn-sm btn-amap-light mt-1">'.\Asset::icon('envelope').' '.s("Proposer à la liste d'attente").'</a>';
				} else if($contract['placesLeft'] > 0) {
					$cells .= '<a href="'.ContractUi::urlContract($eStructure, $eContract).'" class="btn btn-sm btn-amap-light mt-1">'.s("Voir le contrat").'</a>';
				}
			$cells .= '</div>';

			$rows .= \main\DesignUi::getRow('div', $cells);

		}

		return \main\DesignUi::getRows($rows);

	}

	/**
	 * Une date par diapositive, la plus proche montrée d'abord, entre deux chevrons qui la nomment
	 * comme la météo du menu (`structure\DashboardUi`). Chaque date dit son créneau, puis tous les
	 * producteurs qui la livrent, en une seule liste : le bloc prend la hauteur de la date la plus
	 * chargée, et ne dépend plus du nombre de dates. La permanence se lit dans le bloc voisin
	 * (`getDuties()`), date par date.
	 *
	 * Sans date à venir, le rappel de l'écran des distributions, dans les mêmes mots
	 * (`DistributionUi::getLastSentence()`), et « Poser les dates » dans la forme des gestes des autres
	 * blocs de l'AMAP.
	 */
	private function getDistributions(\structure\Structure $eStructure, array $values): string {

		if($values['distributions'] === []) {

			$h = '<div class="util-empty">'.s("Aucune distribution à venir.").' '.DistributionUi::getLastSentence($values['last'], $values['withYear']).'</div>';

			if($values['create']) {
				$h .= '<div class="mt-1">';
					$h .= '<a href="'.DistributionUi::urlCreateCollection($eStructure).'" class="btn btn-sm btn-amap-light">'.\Asset::icon('calendar-plus').' '.s("Poser les dates").'</a>';
				$h .= '</div>';
			}

			return $h;

		}

		$slides = [];

		foreach($values['distributions'] as $position => $distribution) {

			$slides[] = [
				'content' => self::getSlotLine($distribution).(($distribution['producers'] === []) ?
					'<div class="color-muted">'.s("Aucun producteur").'</div>' :
					ProducerUi::getVignettes(self::getProducers($distribution['producers']))),
				'label' => mb_ucfirst(\dashboard\DashboardUi::getDate($distribution['date'], $values['today'], $values['tomorrow'], $distribution['withYear'])),
				'current' => ($position === 0)
			];

		}

		return \main\DesignUi::getCarousel($slides, nav: TRUE);

	}

	/** Le créneau sous la date, centré comme elle entre les chevrons. */
	private static function getSlotLine(array $distribution): string {

		$slot = DistributionUi::getSlotLine($distribution['slotStart'], $distribution['slotEnd']);

		if($slot === NULL) {
			return '';
		}

		return '<div class="util-annotation text-center mb-1">'.mb_ucfirst($slot).'</div>';

	}

	/**
	 * Les producteurs que le bloc reçoit en scalaires (`DashboardLib::getProducer()`), rendus à la
	 * forme qu'attend leur médaillon.
	 *
	 * @return \structure\Structure[]
	 */
	private static function getProducers(array $producers): array {

		return array_map(fn(array $producer) => new \structure\Structure($producer), $producers);

	}

	/**
	 * Les places à pourvoir en grand, jusqu'à la dernière date regardée, puis une ligne par date qui
	 * manque de monde, avec la pastille de sa ligne sur la page Permanences (`DutyUi::getFilledBadge()`).
	 * Aucune date du bloc n'est complète : `DutyLib::getToStaff()` ne garde que celles qui manquent de
	 * monde. Le bloc dit quand l'alerte au bureau est partie, le courriel que `DutyLib::alert()` envoie
	 * à l'adresse légale du collectif.
	 *
	 * La ligne entière mène là où l'on inscrit quelqu'un, chevron au bout : le panneau du poste quand la
	 * date n'en a qu'un à pourvoir, la page Permanences sinon, le panneau ne recevant qu'un poste. Sans
	 * le droit du panneau, elle se lit sans mener nulle part, comme la case d'un poste sur la page
	 * (`DutyUi::getDutyCell()`). Le panneau ouvert d'ici poste une origine que la page ne connait pas
	 * (`dashboard`), et retombe donc sur le rechargement de l'accueil (`page/volunteer.p.php`).
	 */
	private function getDuties(\structure\Structure $eStructure, array $values): string {

		$until = \util\DateUi::textual($values['until'], $values['untilWithYear'] ? \util\DateUi::DATE : \util\DateUi::DAY_MONTH);

		$h = \dashboard\DashboardUi::getValue(\util\TextUi::number($values['places']), p("place de permanence à pourvoir jusqu'au {date}", "places de permanence à pourvoir jusqu'au {date}", $values['places'], ['date' => $until]));

		$rows = '';

		foreach($values['dates'] as $date) {

			$day = '<div>'.\dashboard\DashboardUi::getDate($date['date'], $values['today'], $values['tomorrow'], $date['withYear']).'</div>';
			$badge = DutyUi::getFilledBadge($date['staffing'], $date['places'], $date['filled']);

			// La pastille et le chevron se tiennent dans la dernière cellule, la seule que `util-row`
			// ne laisse pas rétrécir : c'est la date qui passe à la ligne quand la colonne se resserre.
			if($date['assertVolunteer'] === FALSE) {
				$rows .= \main\DesignUi::getRow('div', $day.'<div>'.$badge.'</div>');
				continue;
			}

			$url = ($date['dutyToStaff'] === NULL) ?
				DutyUi::urlList($eStructure) :
				VolunteerUi::urlCreate(new Duty(['id' => $date['dutyToStaff']]), 'dashboard');

			$rows .= \main\DesignUi::getRow('a', $day.'<div>'.$badge.' '.\Asset::icon('chevron-right').'</div>', attributes: ['href' => $url]);

		}

		$h .= \main\DesignUi::getRows($rows);

		if($values['alertedAt'] !== NULL) {
			$h .= '<p class="util-annotation">'.s("L'alerte au bureau est partie le {date}.", ['date' => \util\DateUi::textual($values['alertedAt'], \util\DateUi::DAY_MONTH)]).'</p>';
		}

		return $h;

	}

	/** Un chiffre par geste qui attend, dans l'ordre où l'adhésion avance. Un compte nul ne se montre pas. */
	private function getMemberships(array $values): string {

		$figures = [
			'due' => fn(int $value) => p("adhérent doit sa cotisation", "adhérents doivent leur cotisation", $value),
			'remindable' => fn(int $value) => p("adhésion à relancer", "adhésions à relancer", $value)
		];

		$h = '<div class="dashboard-univers-pair">';

			foreach($figures as $key => $label) {

				if($values[$key] > 0) {
					$h .= \dashboard\DashboardUi::getValue(\util\TextUi::number($values[$key]), $label($values[$key]));
				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le nombre de changements en attente en grand, comme les permanences, puis une ligne par
	 * changement. Le bureau n'y répond pas : la réponse est au producteur, et chaque ligne le nomme.
	 */
	private function getChanges(\structure\Structure $eStructure, array $values): string {

		$h = \dashboard\DashboardUi::getValue(\util\TextUi::number(count($values)), p("changement de produit en attente du producteur", "changements de produit en attente des producteurs", count($values)));

		$rows = '';

		foreach($values as $change) {
			$rows .= \main\DesignUi::getRow('div', $this->getChange($eStructure, $change));
		}

		$h .= \main\DesignUi::getRows($rows);

		return $h;

	}

	/**
	 * Qui change de formule, la formule d'avant et celle d'après à partir du jour où elle servirait, le
	 * producteur qui doit répondre, puis la souscription, ouverte comme depuis la fiche de l'adhérent :
	 * elle dit le prix avant et après, et sa flèche ramène à la fiche.
	 */
	private function getChange(\structure\Structure $eStructure, array $change): string {

		$eSubscription = new Subscription([
			'id' => $change['subscription'],
			'contract' => new Contract([
				'producer' => new Producer(['id' => $change['producer'], 'amap' => $eStructure])
			])
		]);

		$values = [
			'before' => self::getChangeProduct($change['productCurrent'], $change['numberCurrent']),
			'after' => self::getChangeProduct($change['product'], $change['number'])
		];

		$h = '<div>';
			$h .= '<div><b>'.s("{value} demande à changer de produit", encode($change['customerName'])).'</b></div>';
			$h .= '<div class="util-annotation">';
				$h .= ($change['date'] === NULL)
					? s("{before} → {after}", $values)
					: s("{before} → {after} à partir du {day}", $values + ['day' => lcfirst(DistributionUi::getDayTitle($change['date'], $change['withYear']))]);
			$h .= '</div>';
			$h .= '<div class="util-annotation">'.s("La réponse revient au producteur {value}", encode($change['producerName'])).'</div>';
			$h .= '<a href="'.SubscriptionUi::urlCollectiveForCustomer($eSubscription, new \selling\Customer(['id' => $change['customer']])).'" class="btn btn-sm btn-amap-light mt-1">'.s("Voir la souscription").'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une formule du changement, précédée de la vignette de son produit quand il en a une : le disque
	 * gris de `getVignette()` ne dit rien du produit. Elle tient dans la ligne d'annotation, d'où sa
	 * taille, celle d'un produit nommé au fil d'une ligne de texte dans le paquet.
	 */
	private static function getChangeProduct(array $product, ?float $number): string {

		$eProduct = new \product\Product($product);

		$h = ($eProduct['vignette'] === NULL) ? '' : \product\ProductUi::getVignette($eProduct, '1.5rem', public: TRUE).' ';
		$h .= ContractProductUi::getName(new ContractProduct([
			'product' => $eProduct,
			'number' => $number
		]));

		return $h;

	}

	/**
	 * Un chiffre par sorte d'invitation, sur le modèle des adhésions. Un compte nul ne se montre pas.
	 * Le geste de pied mène à la liste des producteurs dès qu'un producteur est invité, à l'équipe
	 * sinon (`DashboardLib::getUrl()`).
	 */
	private function getInvites(array $values): string {

		$figures = [
			'producers' => fn(int $value) => p("producteur invité", "producteurs invités", $value),
			'admins' => fn(int $value) => p("administrateur invité", "administrateurs invités", $value)
		];

		$h = '<div class="dashboard-univers-pair">';

			foreach($figures as $key => $label) {

				if($values[$key] > 0) {
					$h .= \dashboard\DashboardUi::getValue(\util\TextUi::number($values[$key]), $label($values[$key]));
				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le nombre, puis ce qui manque à la structure, nommé par la liste du bloc de ses écrans AMAP
	 * (`ProducerUi::getLegalTodo()`). La seconde phrase dépend de la tâche de nuit, qui a déjà sauté ces
	 * ventes ou les sautera : avant la date, la ligne prévient au futur ; après, elle constate au passé,
	 * et le retard que la file met en rouge compte depuis la plus ancienne. Le producteur lit ce qui
	 * arrive à ses ventes, pas le statut qu'elles gardent en base.
	 *
	 * Le jour est toujours nommé et daté, jamais « aujourd'hui » ni « demain »
	 * (`DashboardUi::getDate()`), que « la distribution du » ne sait pas précéder.
	 */
	private function getLegal(array $values): string {

		$day = lcfirst(\util\DateUi::getDayName((int)date('N', strtotime($values['dueAt'])))).' '.\util\DateUi::textual($values['dueAt'], \util\DateUi::DAY_MONTH);

		$what = p("vente d'AMAP attend {missing} de votre structure", "ventes d'AMAP attendent {missing} de votre structure", $values['sales'], ['missing' => \structure\StructureUi::getLegalMissingList($values['missing'])]);

		if($values['waitingDays'] === NULL) {
			$why = p("Sans vos informations légales, elle restera non livrée et non facturée après la distribution du {day}", "Sans vos informations légales, elles resteront non livrées et non facturées après la distribution du {day}", $values['sales'], ['day' => $day]);
		} else {
			$why = p("Sans vos informations légales, elle est restée non livrée et non facturée après la distribution du {day}", "Sans vos informations légales, elles sont restées non livrées et non facturées après la distribution du {day}", $values['sales'], ['day' => $day]);
		}

		return new \dashboard\DashboardUi()->getQueueLine(
			$values['sales'],
			$what,
			$why,
			$values['waitingDays']
		);

	}

}
?>
