<?php
namespace structure;

class FeatureUi {

	use \Notifiable;

	public function __construct() {
		\Asset::css('structure', 'structure.css');
	}

	/**
	 * Les interrupteurs d'un producteur, sur la forme de `StructureCommunityUi::getFeatures()` : une carte par
	 * fonctionnalité, appliquée au geste, confirmée à l'extinction seulement.
	 *
	 * Le temps de travail et la RH dépendent de la production, ce que leur retrait sous sa carte montre. Production
	 * éteinte, leurs interrupteurs restent visibles, éteints et verrouillés, avec la raison : leur valeur reste en
	 * base et revient au rallumage, éteindre la production n'écrivant ni l'une ni l'autre.
	 *
	 * `$acceptHrOffer` est l'état que la page a lu (`Structure::acceptHrOffer()`). Sans l'offre, l'interrupteur de la
	 * RH montre son réglage et se verrouille, allumé comme éteint, avec l'offre qui l'ouvre : la RH ne s'atteint
	 * plus, et le réglage attend l'offre.
	 *
	 * Les cagnottes suivent, hors de la production : l'interrupteur montre ou retire leur entrée du menu, et la
	 * première cagnotte ouverte pour un client l'allume aussi (`WalletLib`). Éteint, les cagnottes ouvertes
	 * restent utilisables et se retrouvent sous l'onglet des clients.
	 *
	 * La caisse mobile vient en dernier, hors de la production, sans interrupteur : `$cAccessTokenMarketMobile` porte
	 * ses téléphones, NULL là où la carte ne s'affiche pas.
	 */
	public function getFeatures(Structure $eStructure, bool $hrSubscription, bool $acceptHrOffer, ?\Collection $cAccessTokenMarketMobile = NULL, bool $marketMobileOpening = FALSE, bool $marketMobileOffer = FALSE, bool $contractsOpen = FALSE, bool $contractsOffer = FALSE, bool $contractsActive = FALSE): string {

		$production = $eStructure->conf(Feature::class)['production'];
		$time = ($production and $eStructure->conf(Feature::class)['time']);
		// Le réglage, et non `acceptHr()` : une RH allumée hors de l'offre se montre allumée.
		$hr = ($production and $eStructure->conf(Feature::class)['hasHr']);

		$h = '<div class="util-cards">';

			$h .= $this->getDeck(
				'leaf', 'production', s("Production"), s("Le planning, les séries, l'assolement, les espèces, le matériel et les analyses de culture."),
				$production,
				[
					'data-ajax' => '/structure/feature:doUpdateProduction',
					'post-id' => $eStructure->conf(Feature::class)['id'],
					'post-production' => $production ? 0 : 1,
					'data-confirm' => $production ? $this->getConfirmProduction($time, $hr) : NULL,
				]
			);

			$h .= '<div class="util-cards structure-features-dependent">';

			$h .= $this->getDeck(
				'clock', 'production', s("Temps de travail"), s("Le temps passé sur chaque intervention du planning, les heures de travail par jour et l'analyse du temps de travail."),
				$time,
				[
					'data-ajax' => '/structure/feature:doUpdateTime',
					'post-id' => $eStructure->conf(Feature::class)['id'],
					'post-time' => $time ? 0 : 1,
					'data-confirm' => $time ? $this->getConfirmTime($hr) : NULL,
					'disabled' => ($production === FALSE),
				],
				info: $production ? '' : s("Le temps de travail se saisit dans le planning et ne s'active qu'avec la production.")
			);

			if($production === FALSE) {
				$hrInfo = s("La RH ne s'active qu'avec la production.");
			} else if($hrSubscription) {
				$hrInfo = s("La RH sera réservée aux offres {gestion} et {pilotage} dès leur activation.", [
					'gestion' => self::getOfferFriend('gestion'),
					'pilotage' => self::getOfferFriend('pilotage')
				]);
			} else if($acceptHrOffer === FALSE) {
				$hrInfo = s("La RH est accessible à partir de l'offre {gestion}.", [
					'gestion' => self::getOfferFriend('gestion')
				]);
			} else {
				$hrInfo = '';
			}

			// La valeur part sous `value` : l'analyseur HTML abaisse les noms d'attributs (`feature.p.php`).
			$h .= $this->getDeck(
				'people-fill', 'production', s("RH"), s("Les contrats de travail, les absences, les heures de travail par jour, les heures supplémentaires et la synthèse mensuelle à transmettre pour la paie."),
				$hr,
				[
					'data-ajax' => '/structure/feature:doUpdateHr',
					'post-id' => $eStructure->conf(Feature::class)['id'],
					'post-value' => $hr ? 0 : 1,
					'data-confirm' => $hr ? $this->getConfirmHr($time) : NULL,
					'disabled' => ($production === FALSE or $acceptHrOffer === FALSE),
				],
				info: $hrInfo
			);

			$h .= '</div>';

			if(
				StructureSetting::hasCommercialisationApp() and
				$eStructure->isLegal()
			) {

				$wallet = $eStructure->conf(Feature::class)['wallet'];

				$h .= $this->getDeck(
					'piggy-bank', 'commercialisation', s("Cagnottes"), s("Les cagnottes de vos clients, à créditer et à utiliser pour régler leurs achats en boutique et au marché."),
					$wallet,
					[
						'data-ajax' => '/structure/feature:doUpdateWallet',
						'post-id' => $eStructure->conf(Feature::class)['id'],
						'post-wallet' => $wallet ? 0 : 1,
					]
				);

				if($contractsOpen) {

					$contracts = $eStructure->conf(Feature::class)['hasContracts'];

					if($contractsOffer === FALSE) {
						$contractsInfo = s("Les abonnements sont accessibles à partir de l'offre {gestion}.", [
							'gestion' => self::getOfferFriend('gestion')
						]);
					} else if($contracts and $contractsActive) {
						$contractsInfo = s("Des abonnements sont en cours, et ils sont servis jusqu'à leur dernière livraison.");
					} else {
						$contractsInfo = '';
					}

					// La valeur part sous `value`, comme la RH. Éteindre est fermé tant qu'un abonnement est en cours.
					$h .= $this->getDeck(
						'basket', 'commercialisation', s("Abonnements"), s("Des abonnements à un panier, à dates fixes ou en nombre de livraisons."),
						$contracts,
						[
							'data-ajax' => '/structure/feature:doUpdateContracts',
							'post-id' => $eStructure->conf(Feature::class)['id'],
							'post-value' => $contracts ? 0 : 1,
							'disabled' => (($contracts === FALSE and $contractsOffer === FALSE) or ($contracts and $contractsActive)),
						],
						info: $contractsInfo
					);

				}

			}

			if($cAccessTokenMarketMobile !== NULL) {
				$h .= $this->getMarketMobile($eStructure, $cAccessTokenMarketMobile, $marketMobileOpening, $marketMobileOffer);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les téléphones où l'application Caisse mobile est connectée, une ligne par connexion d'une personne qui
	 * gère les ventes, la plus récente en tête, avec sa coupure. Sans l'offre, la tête porte celle qui l'ouvre et
	 * aucune liste ne suit : aucun téléphone ne peut encaisser pour la structure. Avant l'ouverture des offres, la tête
	 * annonce la réserve à venir et la liste reste. La tête s'écrit comme celle de `getDeck()`, l'offre sous la
	 * phrase.
	 */
	protected function getMarketMobile(Structure $eStructure, \Collection $cAccessToken, bool $opening, bool $offer): string {

		if($opening) {
			$info = s("La caisse mobile sera réservée aux offres {gestion} et {pilotage} dès leur activation.", [
				'gestion' => self::getOfferFriend('gestion'),
				'pilotage' => self::getOfferFriend('pilotage')
			]);
		} else if($offer === FALSE) {
			$info = s("La caisse mobile est accessible à partir de l'offre {gestion}.", [
				'gestion' => self::getOfferFriend('gestion')
			]);
		} else {
			$info = '';
		}

		$h = '<div class="util-deck'.($offer ? ' util-deck-open' : '').'">';
			$h .= \main\DesignUi::getDeckHead(
				'phone', 'commercialisation', s("Caisse mobile"),
				s("L'application pour tenir la caisse enregistreuse des marchés sur un iPhone ou un téléphone Android. Les personnes de l'équipe qui ont le droit de gérer les ventes s'y connectent avec leur compte."),
				more: ($info === '') ? '' : \util\FormUi::info($info)
			);

			if($offer) {

				$h .= '<div class="util-deck-fold">';

					if($cAccessToken->empty()) {
						$h .= '<div class="util-deck-row"><span class="util-deck-row-name"><span class="util-empty">'.s("Aucun téléphone n'est connecté.").'</span></span></div>';
					} else {

						// Deux connexions de la même personne sous le même nom d'appareil ne se distinguent que par l'heure
						$homonyms = array_count_values($cAccessToken->makeArray(fn($eAccessToken) => $eAccessToken['user']['id'].'|'.$eAccessToken['name']));

						foreach($cAccessToken as $eAccessToken) {
							$h .= $this->getMarketMobileRow($eStructure, $eAccessToken, $homonyms[$eAccessToken['user']['id'].'|'.$eAccessToken['name']] > 1);
						}

					}

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un téléphone : la personne, l'appareil en gris à côté comme le numéro d'un TPE, et la dernière activité dessous,
	 * qui est la création du dernier jeton de la connexion, que l'application renouvelle en s'en servant. L'appareil
	 * est le nom que l'application envoie à la connexion, absent si elle ne l'envoie pas. `$withTime` ajoute l'heure à
	 * une ligne que sa date ne distingue pas d'une autre, même personne et même appareil.
	 */
	protected function getMarketMobileRow(Structure $eStructure, \api\AccessToken $eAccessToken, bool $withTime): string {

		$eUser = $eAccessToken['user'];

		$person = \user\UserUi::name($eUser);
		$device = ($eAccessToken['name'] === NULL) ? NULL : encode($eAccessToken['name']);

		$confirm = s("{person} devra se reconnecter sur ce téléphone pour encaisser, ici et dans ses autres structures. Pour lui retirer la caisse de cette structure, retirez-lui la gestion des ventes dans l'équipe. Continuer ?", [
			'person' => $person
		]);

		$item = '<a data-ajax="/structure/feature:doRevokeMarketMobile" post-structure="'.$eStructure['id'].'" post-id="'.$eAccessToken['id'].'" data-confirm="'.$confirm.'" class="dropdown-item">'.s("Déconnecter ce téléphone").'</a>';

		$h = '<div class="util-deck-row">';

			$h .= '<div class="util-deck-row-name">';
				$h .= '<b>'.$person.'</b>';
				if($device !== NULL) {
					$h .= ' <span class="color-muted">'.$device.'</span>';
				}
				if($withTime) {
					$activity = s("Dernière activité le {date} à {time}", [
						'date' => \util\DateUi::numeric($eAccessToken['createdAt'], \util\DateUi::DATE),
						'time' => \util\DateUi::numeric($eAccessToken['createdAt'], \util\DateUi::TIME_HOUR_MINUTE)
					]);
				} else {
					$activity = s("Dernière activité le {value}", \util\DateUi::numeric($eAccessToken['createdAt'], \util\DateUi::DATE));
				}
				$h .= '<p class="util-annotation">'.$activity.'</p>';
			$h .= '</div>';

			$h .= \main\DesignUi::getGear($item, $person.($device === NULL ? '' : ' · '.$device), 'btn-sm');

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les fonctionnalités en bêta (`StructureSetting::BETAS`), sous les autres, une carte par bêta que la structure
	 * peut utiliser : sans aucune, pas de section. Sans abonnement (`Structure::acceptBeta()`), une seule carte d'offres
	 * pour toute la section, au-dessus des cartes, et des interrupteurs verrouillés : éteindre reste permis à qui a
	 * allumé avant que son abonnement tombe. `$featureOffer` est l'offre que la page a lue (`StructureLib::getFeatureOffer()`).
	 */
	public function getBetas(Structure $eStructure, bool $acceptBeta, array $featureOffer): string {

		$eFeature = $eStructure->conf(Feature::class);

		$decks = '';

		foreach(StructureSetting::BETAS as $beta) {

			$decks .= match($beta) {
				// Ouvert à toutes, le tableau de bord n'a plus d'interrupteur (L168).
				'betaDashboard' => '',
			};

		}

		if($decks === '') {
			return '';
		}

		$h = \main\DesignUi::getTitle('h3', s("Essayer les fonctionnalités en bêta"), class: 'mt-2');
		$h .= \main\DesignUi::getCallout('info', s("Ces fonctionnalités sont en cours de développement. Elles peuvent changer sans préavis et comporter des bugs."));

		if($acceptBeta === FALSE) {

			$h .= '<div class="mb-2">'.implode('', StructureUi::getObserverEntries(
				'getFeatureLockEntries',
				$eStructure,
				Structure::FEATURE_BETA,
				$featureOffer,
				function(?string $offer, bool $trial = FALSE) {

					if($trial) {
						return s("Elles ne sont pas comprises dans votre essai et s'ouvrent avec la souscription à l'offre {offer}.", ['offer' => $offer]);
					}

					return s("Les fonctionnalités en bêta sont réservées aux abonnés.");

				},
				TRUE
			)).'</div>';

		}

		$h .= '<div class="util-cards">'.$decks.'</div>';

		return $h;

	}

	// La bêta part sous `beta` et sa valeur sous `value`, l'analyseur HTML abaissant les noms d'attributs (`feature.p.php`).
	protected function getBetaAttributes(Feature $eFeature, string $beta, bool $acceptBeta, string $confirm): array {

		$active = $eFeature[$beta];

		return [
			'data-ajax' => '/structure/feature:doUpdateBeta',
			'post-id' => $eFeature['id'],
			'post-beta' => $beta,
			'post-value' => $active ? 0 : 1,
			'data-confirm' => $active ? $confirm : NULL,
			'disabled' => ($active === FALSE and $acceptBeta === FALSE),
		];

	}

	// Le cachet muet, qui marque une bêta sans rien ouvrir ; celui qui s'ouvre sur sa phrase et sur le chemin de son interrupteur est un lien, rendu par getBetaStampMenu().
	public static function getBetaStamp(): string {
		return '<span class="util-stamp">'.s("Bêta").'</span>';
	}

	/**
	 * Le libellé de chaque fonctionnalité déclarée à `FeatureLib`, par sa clé. Le package qui la déclare
	 * la nomme dans son `StructureObserverUi::getFeatureLabels()`, à côté du `StructureObserverLib` qui la
	 * déclare : la traduction revient à la présentation, et la clé reste ce que la base et l'API portent.
	 *
	 * @return array<string, string>
	 */
	public static function getLabels(): array {
		return array_merge(...self::notify('getFeatureLabels'));
	}

	/**
	 * Le mot du cachet d'une fonctionnalité déclarée (`FeatureLib::getStatus()`), `NULL` pour une
	 * fonctionnalité lancée ou une absence de clé, qui ne portent pas de cachet.
	 */
	public static function getStatusWord(?string $status): ?string {

		return match($status) {
			NULL, FeatureLib::LAUNCHED => NULL,
			FeatureLib::BETA => s("Bêta"),
			FeatureLib::NOT_YET => s("Pas encore disponible"),
		};

	}

	/**
	 * Le cachet au bout d'un nom, le même que celui de `getBetaStamp()`, détaché du nom par sa marge.
	 */
	public static function getStatusStamp(?string $status): string {

		$word = self::getStatusWord($status);

		return ($word === NULL) ? '' : '<span class="util-stamp ml-1">'.$word.'</span>';

	}

	/**
	 * Le cachet au bout du titre de l'écran qu'ouvre une bêta (`StructureSetting::BETAS`), qui s'ouvre sur ce qu'elle
	 * veut dire, et, pour qui peut ouvrir l'écran Fonctionnalités, sur le chemin de son interrupteur. Rien quand la
	 * colonne de la bêta est éteinte. À la sortie de bêta, cet appel part avec la colonne, sans quoi le cachet resterait
	 * sur un écran ouvert à tous, avec un lien qui n'éteint plus rien.
	 *
	 * Le lien sort en document entier : la caisse de l'appareil vit dans un document que son service worker contrôle.
	 *
	 * Le tableau de bord (L168), l'import de ventes et les justificatifs (2026-11-16), ouverts à toutes, restent en bêta,
	 * sans interrupteur où mener. Les justificatifs s'écrivent ici en dur plutôt que par `ProofSetting::IS_ACTIVE`, que
	 * base/structure ne peut pas lire : il est dans le code fermé à la publication.
	 */
	public static function getBetaStampMenu(Structure $eStructure, string $beta): string {

		$open = in_array($beta, ['betaDashboard', 'betaSalesImport', 'betaProof'], TRUE);

		if($open === FALSE and $eStructure->conf(Feature::class)[$beta] === FALSE) {
			return '';
		}

		[$title, $text, $link] = match($beta) {
			'betaDashboard' => [
				s("Le tableau de bord est en bêta"),
				s("Il est en cours de développement. Il peut changer sans préavis et comporter des bugs."),
				s("Éteindre le tableau de bord…")
			],
			'betaSalesImport' => [
				s("L'import de ventes est en bêta"),
				s("Il est en cours de développement. Il peut changer sans préavis et comporter des bugs."),
				NULL
			],
			'betaProof' => [
				s("Les justificatifs sont en bêta"),
				s("Ils sont en cours de développement. Ils peuvent changer sans préavis et comporter des bugs."),
				NULL
			],
		};

		$h = '<a class="util-stamp ml-1 dropdown-toggle" data-dropdown="bottom-start">'.s("Bêta").'</a>';
		$h .= '<div class="dropdown-list util-stamp-menu">';
			$h .= '<div class="dropdown-title">'.$title.'</div>';
			$h .= '<div class="dropdown-text">'.$text.'</div>';
			// Les deux questions de l'écran que le lien ouvre (`feature.p.php`, `manage`)
			if($open === FALSE and $eStructure->canManage() and $eStructure->acceptProduction()) {
				$h .= '<div class="dropdown-divider"></div>';
				$h .= '<a href="'.StructureUi::urlSettingsFeatures($eStructure).'" data-ajax-navigation="never" class="dropdown-item">'.$link.'</a>';
			}
		$h .= '</div>';

		return $h;

	}

	// Une offre nommée dans une phrase, avec son ami (`util-friend-inline`). L'ami est recopié de
	// SubscriptionUi::getSoftwareFriend() au lieu de l'appeler, parce que le code publié n'appelle jamais le
	// paquet fermé des abonnements (ClosedBoundarySentinel) : un ami qui change là se change aussi ici.
	public static function getOfferFriend(string $offer): string {

		[$friend, $name] = match($offer) {
			'gestion' => ['luciole-classique', s("Gestion")],
			'pilotage' => ['coccinelle-rouge', s("Pilotage")],
		};

		return '<span class="util-friend-inline">'.\Asset::svg('main', 'friends/'.$friend.'.svg').$name.'</span>';

	}

	protected function getDeck(string $icon, string $domain, string $title, string $text, bool $active, array $attributes, string $info = '', bool $beta = FALSE): string {

		$h = '<div class="util-deck">';
			$h .= \main\DesignUi::getDeckHead(
				$icon,
				// La teinte de la section, allumée comme éteinte : l'interrupteur dit l'état, et le gris de `muted` dirait « indisponible ».
				$domain,
				$title.($beta ? self::getBetaStamp() : ''),
				$text,
				aside: \util\TextUi::switch($attributes, $active, textOn: s("Oui"), textOff: s("Non")),
				more: ($info === '') ? '' : \util\FormUi::info($info)
			);
		$h .= '</div>';

		return $h;

	}

	// Une confirmation ne nomme que ce qui est allumé : elle dit ce que le geste retire.
	protected function getConfirmProduction(bool $time, bool $hr): string {

		if($time and $hr) {
			$dependent = s("Le temps de travail et la RH s'éteignent avec elle.").' ';
		} else if($time) {
			$dependent = s("Le temps de travail s'éteint avec elle.").' ';
		} else if($hr) {
			$dependent = s("La RH s'éteint avec elle.").' ';
		} else {
			$dependent = '';
		}

		return s("La production ne s'affichera plus.").' '.$dependent.s("Les données déjà saisies sont conservées et reviendront si vous rallumez la production. Continuer ?");

	}

	protected function getConfirmHr(bool $time): string {

		if($time) {
			$removed = s("Les contrats, les absences, les heures supplémentaires et la synthèse mensuelle ne s'afficheront plus.");
		} else {
			$removed = s("Les contrats, les absences, la saisie de la journée, les heures supplémentaires et la synthèse mensuelle ne s'afficheront plus.");
		}

		return $removed.' '.s("Les données déjà saisies sont conservées et reviendront si vous rallumez la RH. Continuer ?");

	}

	protected function getConfirmTime(bool $hr): string {

		if($hr) {
			$removed = s("Le temps passé sur les interventions et l'analyse du temps de travail ne s'afficheront plus ; la saisie de la journée reste ouverte par la RH.");
		} else {
			$removed = s("La saisie des heures et l'analyse du temps de travail ne s'afficheront plus.");
		}

		return $removed.' '.s("Les données déjà saisies sont conservées et reviendront si vous rallumez le temps de travail. Continuer ?");

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Structure::model()->describer($property, [
		]);

		switch($property) {

		}

		return $d;

	}

}
