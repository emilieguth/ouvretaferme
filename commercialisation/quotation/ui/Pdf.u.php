<?php
namespace quotation;

/**
 * Le document mensuel, tel qu'il circule.
 *
 * La marque avant le titre, contrairement à l'écran : un document qui sort du
 * produit doit dire d'où il vient avant de dire ce qu'il contient. À l'écran
 * l'inverse est juste, on sait déjà où l'on est.
 */
class PdfUi {

	public function __construct() {
		\Asset::css('quotation', 'quotation.css');
	}

	public function get(\Collection $cQuotation, \Collection $cSectorAll, array $filters, string $date, int $respondents = 0, bool $both = FALSE): string {

		$channel = ($filters['type'] === Reference::PRO) ? 'Pro' : 'Private';

		// Sur la variante « les deux », une cotation entre dans le document dès qu'elle
		// publie **au moins un** des deux circuits : la restreindre à celles qui publient
		// les deux retirerait des prix que le lecteur trouve dans les deux autres
		// variantes.
		$publishes = fn(Quotation $eQuotation) => $both ?
			(($eQuotation['resultPrivate'] ?? NULL) !== NULL or ($eQuotation['resultPro'] ?? NULL) !== NULL) :
			(($eQuotation['result'.$channel] ?? NULL) !== NULL);


		$h = '<div class="quotation-page">';

			// L'en-tête, le titre et le pied viennent de la charte commune : c'est le
			// même châssis que le bilan ou une facture. Ne reste au document que ce
			// qui lui appartient — la portée du relevé, les cotations, l'invitation à
			// le faire circuler.
			$h .= \main\PdfUi::getHeader();

			// La zone distingue deux documents d'un même jour. Le circuit, lui, se lit
			// dans les en-têtes de colonnes du tableau, et la variante des deux les porte
			// tous les deux — il ne pouvait pas tenir lieu de titre.
			$h .= \main\PdfUi::getTitle(
				s("Relevés de prix, {area}", ['area' => encode($this->getAreaName($filters['area']))]),
				implode(' · ', [
					// ⚠️ La forme courte pour la variante double : le lede de la charte est
					// borné à 125 mm (`pdf.css:90`), et « Vente directe et vente aux
					// magasins, prix TTC et HT » y tenait sur deux lignes. Mesuré en DM Sans
					// à 12 px sur le pire cas de date : 577 px pour une boîte de 472.
					$both ?
						s("Tous circuits") :
						(($filters['type'] === Reference::PRO) ? s("Vente aux magasins, prix HT") : s("Vente directe, prix TTC")),
					// La date de l'arrêté et non son mois : le document porte un jour, et
					// deux relevés du même mois n'ont ni les mêmes prix ni le même effectif.
					// Nue, sans « relevé du » : le lede est borné à 125 mm (`pdf.css:90`) et
					// la variante magasin y débordait dès qu'un mois long tombait — 485 px
					// contre 472 sur « 30 septembre », mesuré en DM Sans à 12 px.
					\util\DateUi::textual($date, \util\DateUi::DATE),
					$this->getOrganicName($filters['organic']),
				])
			);

			$published = $cQuotation->find($publishes);

			$figures = [];

			// L'effectif se compte sur le détail par structure, purgé au bout de
			// DAILY_RETENTION jours. Le document porte l'arrêté du mois clos, donc
			// toujours au-delà : le chiffre n'existe plus, et il s'affichait « 0 ».
			// Un document qui tait une mesure vaut mieux qu'un document qui en invente une.
			if($respondents > 0) {
				$figures[] = [\util\TextUi::number($respondents), s("producteurs")];
			}

			$figures[] = [\util\TextUi::number($published->count()), s("produits publiés")];

			$figures[] = [\util\DateUi::numeric($date), s("date d'arrêté")];

			$h .= \main\PdfUi::getFigures($figures);

			$h .= '<div class="quotation-page-note">'.ResultUi::getDisclaimer().'</div>';

			$h .= $this->getPromotion();

			foreach($cSectorAll as $eSector) {

				$cSector = $cQuotation->find(
					fn(Quotation $eQuotation) => ($eQuotation['sector']->is($eSector) and $publishes($eQuotation))
				);

				if($cSector->empty()) {
					continue;
				}

				$h .= '<div class="quotation-page-block">';
					$h .= '<div class="quotation-page-sector">'.encode($eSector['name']).'</div>';
					$h .= $both ? $this->getBothTable($cSector) : $this->getTable($cSector, $channel);
				$h .= '</div>';

			}

			// Sans structure : le document est publié par Ouvretaferme et n'appartient à
			// aucune ferme, le pied perd donc sa colonne d'identité légale.
			$h .= \main\PdfUi::getFooter(
				note: s("Prix arrêtés au {date}, relevés sans valeur contractuelle. Une cotation n'est publiée qu'à partir de {minimum} producteurs pour la France, {minimumLocal} pour une région ou un département.", [
					'date' => \util\DateUi::numeric($date),
					'minimum' => ReferenceLib::MINIMUM,
					'minimumLocal' => ReferenceLib::MINIMUM_LOCAL,
				]),
			);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le relevé d'un groupe : un document de structure, au nom du groupe, avec son mot.
	 *
	 * Sans les deux encarts du relevé national : le groupe distribue ce document à ses
	 * fermes, qui savent d'où il vient.
	 */
	public function getCommunity(\structure\Structure $eStructureCommunity, \structure\Community $eCommunity, Collect $eCollect, \Collection $cQuotationPublished, \Collection $cSectorAll, string $scope, ?string $type, string $date, array $zones, bool $range = FALSE): string {

		$channel = ($type === Reference::PRO) ? 'Pro' : 'Private';

		$h = '<div class="quotation-page">';

			$h .= \main\PdfUi::getHeader();

			$h .= \main\PdfUi::getStructure($eStructureCommunity, $this->getZonesTitle($eStructureCommunity, $zones), implode(' · ', [
				encode(self::getScopeName($eStructureCommunity, $eCommunity, $scope, $eCollect)),
				match($type) {
					NULL => s("tous circuits"),
					Reference::PRIVATE => s("vente directe, prix TTC"),
					Reference::PRO => s("vente en magasin, prix HT"),
				},
				s("relevé du {value}", \util\DateUi::numeric($date)),
			]));

			$h .= \main\PdfUi::getFigures($this->getZonesFigures($eStructureCommunity, $zones, $cQuotationPublished, $date));

			if($eCollect->notEmpty() and $eCollect['word'] !== NULL) {

				$h .= '<div class="quotation-page-word">';
					$h .= '<div class="quotation-page-sector">'.s("Le mot du réseau").'</div>';
					$h .= '<p>'.CollectUi::getWordHtml($eCollect['word']).'</p>';
					$h .= '<p class="quotation-page-word-sign">'.\user\UserUi::name($eCollect['wordBy']).', '.encode($eStructureCommunity['name']).'</p>';
				$h .= '</div>';

			}

			foreach($cSectorAll as $eSector) {

				$cQuotationSector = $cQuotationPublished->find(fn(Quotation $eQuotation) => $eQuotation['sector']->is($eSector));

				if($cQuotationSector->empty()) {
					continue;
				}

				$h .= '<div class="quotation-page-block">';
					$h .= '<div class="quotation-page-sector">'.encode($eSector['name']).'</div>';

					if($type === NULL) {
						$h .= $this->getBothTable($cQuotationSector, countIcon: TRUE, range: TRUE);
					} else if(count($zones) > 1) {
						$h .= $this->getZonesTable($eStructureCommunity, $cQuotationSector, $zones, $channel, $range);
					} else {
						$h .= $this->getTable($cQuotationSector, $channel, TRUE);
					}

				$h .= '</div>';

			}

			// Le seuil d'une collecte est le sien, le même pour chacune de ses zones
			// (`ReferenceLib::calculateCollect()`).
			$minimum = $eCollect->empty() ? $eCommunity['quotationMinimum'] : $eCollect->getMinimum($eCommunity);

			$h .= \main\PdfUi::getFooter(
				$eStructureCommunity,
				note: match($scope) {
					PdfLib::COMMUNITY => $this->isNetworkAlone($eStructureCommunity, $zones) ?
						s("Prix arrêtés au {date}, relevés sans valeur contractuelle. Un prix n'est publié qu'à partir de {minimum} fermes {of}.", [
							'date' => \util\DateUi::numeric($date),
							'minimum' => $minimum,
							'of' => \structure\StructureUi::getText($eStructureCommunity, 'of'),
						]) :
						s("Prix arrêtés au {date}, relevés sans valeur contractuelle. Un prix n'est publié dans une zone qu'à partir de {minimum} fermes.", [
							'date' => \util\DateUi::numeric($date),
							'minimum' => $minimum,
						]),
					PdfLib::REGION => s("Prix arrêtés au {date}, relevés sans valeur contractuelle. Un prix n'est publié qu'à partir de {minimum} fermes de la région.", [
						'date' => \util\DateUi::numeric($date),
						'minimum' => ReferenceLib::MINIMUM_LOCAL,
					]),
				}
			);

		$h .= '</div>';

		return $h;

	}

	private function isNetworkAlone(\structure\Structure $eStructureCommunity, array $zones): bool {
		return (count($zones) === 1 and ($zones[0]['area'] === NULL or $zones[0]['area'] === (string)$eStructureCommunity['id']));
	}

	/**
	 * Le réseau seul garde le titre du relevé : son nom est déjà en tête, au-dessus du titre.
	 */
	private function getZonesTitle(\structure\Structure $eStructureCommunity, array $zones): string {

		if($this->isNetworkAlone($eStructureCommunity, $zones)) {
			return s("Relevés de prix");
		}

		$names = array_map(function(array $zone) use($eStructureCommunity) {

			if($zone['area'] === (string)$eStructureCommunity['id']) {
				return s("tout le réseau");
			}

			return $this->getCollectAreaName($eStructureCommunity, $zone['area']);

		}, $zones);

		return match(count($names)) {
			1 => s("Relevés de prix, {zone}", ['zone' => $names[0]]),
			2 => s("Relevés de prix, {first} et {second}", ['first' => $names[0], 'second' => $names[1]]),
			3 => s("Relevés de prix, {first}, {second} et {third}", ['first' => $names[0], 'second' => $names[1], 'third' => $names[2]]),
			4 => s("Relevés de prix, {first}, {second}, {third} et {fourth}", ['first' => $names[0], 'second' => $names[1], 'third' => $names[2], 'fourth' => $names[3]]),
		};

	}

	/**
	 * Plusieurs zones ont chacune leur effectif, et leur nombre de cotations ne se compare pas d'un
	 * document à l'autre : il cède sa place. Dès trois zones, la date d'arrêté cède la sienne, le
	 * pied de page la portant déjà.
	 */
	private function getZonesFigures(\structure\Structure $eStructureCommunity, array $zones, \Collection $cQuotationPublished, string $date): array {

		$figures = [];

		foreach($zones as $zone) {

			if($zone['respondents'] === NULL) {
				continue;
			}

			$figures[] = [
				\util\TextUi::number($zone['respondents']),
				(count($zones) === 1) ?
					s("producteurs") :
					s("producteurs, {zone}", ['zone' => $this->getCollectAreaName($eStructureCommunity, $zone['area'])]),
			];

		}

		if(count($zones) === 1) {
			$figures[] = [\util\TextUi::number($cQuotationPublished->count()), s("cotations")];
		}

		if(count($figures) < 3) {
			$figures[] = [\util\DateUi::numeric($date), s("date d'arrêté")];
		}

		return $figures;

	}

	/**
	 * Le nom d'une zone d'une collecte. Un département d'outre-mer hors liste (`975`, `98`) n'a pas de
	 * nom et garde son code.
	 */
	public function getCollectAreaName(\structure\Structure $eStructureCommunity, string $area): string {

		if($area === (string)$eStructureCommunity['id']) {
			return s("Tout le réseau");
		}

		$region = QuotationSetting::splitCommunityRegionArea($area);

		if($region !== NULL) {
			return QuotationSetting::getRegions()[$region[1]];
		}

		$code = QuotationSetting::getCollectAreaCode($area);

		return \main\FranceUi::getDepartmentNames()[$code] ?? $code;

	}

	private static function getScopeName(\structure\Structure $eStructureCommunity, \structure\Community $eCommunity, string $scope, Collect $eCollect = new Collect()): string {

		if($eCollect->notEmpty() and $eCollect->isOutside() and $scope === PdfLib::COMMUNITY) {
			return s("Fermes du réseau et fermes hors réseau");
		}

		return match($scope) {
			PdfLib::COMMUNITY => \structure\StructureUi::getText($eStructureCommunity, 'farmsTitle'),
			PdfLib::REGION => s("{the} et les autres fermes de {region}", [
				'the' => mb_ucfirst(\structure\StructureUi::getText($eStructureCommunity, 'the')),
				'region' => QuotationSetting::getRegions()[$eCommunity['quotationRegion']],
			]),
		};

	}

	/**
	 * Le téléchargement du relevé d'un groupe : ses fermes, puis sa région quand il en a choisi
	 * une, chacune dans les circuits qu'elle publie, et les deux ensemble quand elle publie les deux.
	 *
	 * Avec l'adresse d'un tableur, le menu le propose sous les PDF, comme le livre des recettes
	 * (`journal\CashReceiptsBookUi::getDownload()`) : chaque entrée porte alors l'icône de son
	 * format, et le bouton celle du téléchargement.
	 *
	 * Une collecte se compose dans un panneau : une seule entrée y mène, où le choix des zones et du
	 * circuit se fait d'un même geste.
	 */
	public static function getCommunityLink(\structure\Structure $eStructureCommunity, \structure\Community $eCommunity, array $circuits, Collect $eCollect = new Collect(), string $spreadsheet = ''): string {

		if($circuits === []) {
			return '';
		}

		$pdf = ($spreadsheet === '') ? '' : \Asset::icon('file-pdf').' ';

		$h = '<a data-dropdown="bottom-end" class="btn btn-outline-primary dropdown-toggle">'.\Asset::icon(($spreadsheet === '') ? 'file-pdf' : 'download').' '.s("Télécharger").'</a>';

		$h .= '<div class="dropdown-list">';

			if($eCollect->notEmpty()) {
				$h .= '<a href="/quotation/community:downloadCollect?id='.$eStructureCommunity['id'].'&collect='.$eCollect['id'].'" class="dropdown-item">'.\Asset::icon('file-pdf').' '.s("Relevé en PDF").'</a>';
				$circuits = [];
			}

			foreach($circuits as $scope => $types) {

				$url = fn(array $query) => CommunityUi::url($eStructureCommunity).'/export?'.http_build_query(['scope' => $scope] + $query);

				$h .= '<div class="dropdown-title">'.encode(self::getScopeName($eStructureCommunity, $eCommunity, $scope)).'</div>';

				foreach($types as $type) {

					$label = match($type) {
						Reference::PRIVATE => s("Vente directe").' <span class="opacity-75">'.s("TTC").'</span>',
						Reference::PRO => s("Vente en magasin").' <span class="opacity-75">'.s("HT").'</span>',
					};

					$h .= '<a href="'.$url(['type' => $type]).'" data-ajax-download data-waiter class="dropdown-item">'.$pdf.$label.'</a>';

				}

				if(count($types) > 1) {
					$h .= '<a href="'.$url(['both' => 1]).'" data-ajax-download data-waiter class="dropdown-item">'.$pdf.s("Les deux").'</a>';
				}

			}

			if($spreadsheet !== '') {
				$h .= '<div class="dropdown-divider"></div>';
				$h .= '<a href="'.$spreadsheet.'" data-ajax-download class="dropdown-item">'.\Asset::icon('file-spreadsheet').' '.s("Tableur").'</a>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le panneau qui compose le relevé d'une collecte : les zones, quatre au plus, et le circuit.
	 *
	 * Le formulaire télécharge par `QuotationCollectDownload`, qui ferme le panneau une fois le
	 * fichier reçu ; un refus répond par ses instructions et le laisse ouvert.
	 */
	public function getCollectPanel(\structure\Structure $eStructureCommunity, Collect $eCollect, array $circuits, array $panelZones): \Panel {

		\Asset::js('quotation', 'collect.js');

		$form = new \util\FormUi(['columns' => 1]);

		$dialogOpen = $form->openAjax(CommunityUi::url($eStructureCommunity).'/export', [
			'method' => 'get',
			'class' => 'panel-dialog',
			'data-ajax-download' => '',
			'data-ajax-class' => 'QuotationCollectDownload',
		]);

			$dialogOpen .= $form->hidden('scope', PdfLib::COMMUNITY);
			$dialogOpen .= $form->hidden('collect', $eCollect);

		$limit = [
			'onchange' => 'QuotationCollect.limitZones(this)',
			'data-zones-max' => PdfLib::ZONES_MAX,
			'data-reason-full' => s("Limite atteinte"),
			'data-reason-both' => s("Pour une seule zone"),
		];

		// Un seul bloc : les zones se cumulent, quel que soit leur niveau. Jamais `array_merge()`, qui
		// renumérote la clé du réseau, un nombre que la sélection compare strictement.
		$values = [$panelZones['network'] => s("Tout le réseau")];
		$closed = [];

		foreach($panelZones['regions'] as $area) {
			$values[$area] = encode($this->getCollectAreaName($eStructureCommunity, $area));
		}

		foreach($panelZones['departments'] as $zone) {

			$label = encode($zone['code'].' '.$this->getCollectAreaName($eStructureCommunity, $zone['area']));

			if($zone['published']) {
				$values[$zone['area']] = $label;
			} else {
				$values[$zone['area']] = $label.' <span class="quotation-collect-download-reason">'.s("Aucun prix publié").'</span>';
				$closed[$zone['area']] = TRUE;
			}

		}

		$zones = $form->checkboxes('areas[]', $values, [array_key_first($values)], [
			'all' => FALSE,
			'callbackCheckboxAttributes' => fn($option, $key) => $limit + (isset($closed[$key]) ? ['disabled' => TRUE, 'data-closed' => '1'] : []),
		]);

		$h = $form->group(
			s("Zones"),
			$zones.\util\FormUi::info(s("Jusqu'à quatre zones.")),
			['data-wrapper' => 'areas']
		);

		$types = [];

		foreach($circuits as $type) {
			$types[$type] = match($type) {
				Reference::PRIVATE => s("Vente directe").' <span class="color-muted">'.s("TTC").'</span>',
				Reference::PRO => s("Vente en magasin").' <span class="color-muted">'.s("HT").'</span>',
			};
		}

		if(count($circuits) > 1) {
			$types[PdfLib::BOTH] = s("Les deux");
		}

		$h .= $form->group(s("Circuit"), $form->radios('type', $types, $circuits[0], [
			'required' => TRUE,
			'onchange' => 'QuotationCollect.refreshZonesPreview(this.firstParent("form"))',
		]));

		// Fermée à l'ouverture : le panneau part d'une zone, qui a déjà sa colonne de fourchette.
		$h .= $form->group(content: $form->checkbox('range', 1, [
			'callbackLabel' => fn($input) => $input.' '.s("Afficher la fourchette"),
			'disabled' => TRUE,
			'onchange' => 'QuotationCollect.refreshZonesPreview(this.firstParent("form"))',
		]), attributes: ['data-wrapper' => 'range', 'class' => 'hide'], nested: TRUE);

		$previewUrl = '/quotation/community:previewCollect?id='.$eStructureCommunity['id'];

		$preview = '<div class="util-composer-preview">';

			$preview .= '<div class="util-preview util-preview-pdf quotation-collect-preview" data-waiting-block data-url="'.encode($previewUrl).'" onrender="QuotationCollect.watchZonesPreview(this)">';
				// Sans `allow-scripts` : un `encode()` oublié dans le relevé ne doit pas devenir un script
				// exécuté dans la session d'un administrateur. `allow-same-origin` laisse le panneau lire
				// la largeur de la barre de défilement ; les deux réunis annuleraient le `sandbox`.
				// Le contenu vient d'`Ajax.Query` et non d'un `src` : une navigation du cadre peut recevoir
				// le shell d'onglets (`SessionLib::needsTabShell()`), un script que ce `sandbox` n'exécute pas.
				$preview .= '<iframe sandbox="allow-same-origin" class="quotation-collect-preview-frame" onload="QuotationCollect.loadZonesPreview(this)"></iframe>';
			$preview .= '</div>';

			$preview .= '<div class="util-preview util-preview-erased quotation-collect-preview-empty hide">';
				$preview .= '<div class="util-empty">'.s("Aucune zone cochée.").'</div>';
			$preview .= '</div>';

			$preview .= '<div class="util-preview util-preview-erased quotation-collect-preview-error hide">';
				$preview .= '<div class="util-empty">'.s("L'aperçu n'a pas pu se charger.").'</div>';
			$preview .= '</div>';

		$preview .= '</div>';

		return new \Panel(
			id: 'panel-quotation-collect-download',
			title: s("Télécharger le relevé"),
			subTitle: encode($eCollect['name']),
			dialogOpen: $dialogOpen,
			dialogClose: $form->close(),
			body: '<div class="util-composer quotation-collect-composer">'.$preview.'<div>'.$h.'</div></div>',
			footer: $form->submit(s("Télécharger le PDF"), ['class' => 'btn btn-primary btn-lg', 'data-waiter' => s("Génération en cours...")]),
		);

	}

	/**
	 * L'aperçu d'un choix de zones et de circuit qui ne publie aucun prix : une phrase à la place de
	 * la page, le téléchargement gardant son refus.
	 */
	public function getCollectPreviewEmpty(): string {
		return '<div class="quotation-page">'.s("Aucun prix publié pour ce choix.").'</div>';
	}

	/**
	 * L'encart qui ferme le document : d'où viennent ces prix, et à qui les passer.
	 *
	 * Un tiers de page et non une ligne de bas de page : ce document circule sans
	 * son contexte — affiché en salle de vente, photographié, transmis de main en
	 * main — et le lecteur suivant n'a aucun moyen de savoir d'où il sort ni comment
	 * y contribuer. C'est le seul endroit où les relevés de prix peuvent se recruter
	 * elle-même.
	 *
	 * L'adresse est écrite en toutes lettres plutôt que posée sur un lien : un
	 * document imprimé ne se clique pas, et une URL qu'on doit recopier doit tenir
	 * sur une ligne et se lire de loin.
	 */
	private function getPromotion(): string {

		// Sans le protocole : ce qui se recopie depuis une feuille de papier, c'est
		// une adresse, pas une URL complète.
		$domain = preg_replace('#^https?://#', '', \Lime::getUrl());

		$h = '<div class="quotation-page-promotion">';

			$h .= '<div class="">';

				$h .= '<div class="quotation-page-promotion-title">'.s("Faites passer le message").'</div>';

				$h .= '<p>'.s("Plus il y a de fermes qui déclarent leurs prix, plus les relevés sont justes et plus ils vous servent. Partagez ce lien avec vos collègues :").'</p>';

				$h .= '<div class="quotation-page-promotion-url">'.encode($domain).'/releves-de-prix</div>';

				$h .= '<p>'.s("Les prix sont consultables par tous les producteurs qui contribuent au relevé :").'</p>';

				$h .= '<ul class="quotation-page-promotion-features">';
					$h .= '<li>'.s("Prix par région et par département").'</li>';
					$h .= '<li>'.s("Prix en vente directe et aux magasins").'</li>';
				$h .= '</ul>';

			$h .= '</div>';

			$h .= '<div class="">';

				$h .= '<div class="quotation-page-promotion-title">'.s("Les relevés de prix sont publiés par {siteName}").'</div>';

				$h .= '<p>'.s("Ouvretaferme, c'est toute votre ferme sur un seul logiciel, conçu pour les circuits courts :").'</p>';

				$h .= '<ul class="quotation-page-promotion-features">';
					$h .= '<li>'.s("Ventes, devis, bons de livraison et facturation").'</li>';
					$h .= '<li>'.s("Facturation électronique gratuite et illimitée").'</li>';
					$h .= '<li>'.s("Boutiques en ligne et caisse enregistreuse").'</li>';
					$h .= '<li>'.s("Comptabilité avec bilan et compte de résultat").'</li>';
					$h .= '<li>'.s("Planification des cultures et suivi du temps de travail").'</li>';
					$h .= '<li>'.s("Site internet et e-mailing pour votre ferme").'</li>';
				$h .= '</ul>';

				$h .= '<div class="quotation-page-promotion-url">'.encode($domain).'</div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le tableau de la variante « les deux » : les deux circuits sur la même ligne.
	 *
	 * La fourchette se lit sous le prix, comme aux zones mises en regard : à six colonnes la ligne
	 * tient encore, avec deux de plus non. Le relevé d'un groupe la porte toujours, parce qu'il part
	 * aux fermes par e-mail, sans panneau où la demander ; le relevé national ne la porte pas.
	 *
	 * Deux colonnes Producteurs, une par circuit : les deux échantillons diffèrent, et un
	 * effectif unique aurait menti sur l'un des deux.
	 */
	private function getBothTable(\Collection $cQuotation, bool $countIcon = FALSE, bool $range = FALSE): string {

		$h = '<table class="pdf-table-bordered quotation-page-table quotation-page-table-both">';

			$h .= '<thead><tr>';
				$h .= '<th class="quotation-page-name">'.s("Produit").'</th>';
				$h .= '<th class="quotation-page-unit">'.s("Unité").'</th>';
				$h .= '<th class="text-end quotation-page-price">'.s("Vente directe").'<small>'.s("TTC").'</small></th>';
				$h .= $this->getCountHeader($countIcon);
				$h .= '<th class="text-end quotation-page-price">'.s("Vente en magasin").'<small>'.s("HT").'</small></th>';
				$h .= $this->getCountHeader($countIcon);
			$h .= '</tr></thead>';

			$h .= '<tbody>';

				foreach($cQuotation as $eQuotation) {

					$h .= '<tr>';
						$h .= '<td class="quotation-page-name">'.encode($eQuotation['name']).'</td>';
						$h .= '<td class="quotation-page-unit">'.encode($eQuotation['unit']['singular']).'</td>';

						// Chaque prix avec son effectif, à côté de lui : les deux circuits
						// n'ont ni le même échantillon ni le même nombre de producteurs, et une
						// colonne unique ne pouvait en dire qu'un. Un circuit qui ne publie pas
						// le prix porte le tiret, et son effectif, qui annote le prix, ne s'écrit pas.
						foreach(['resultPrivate', 'resultPro'] as $key) {

							$result = $eQuotation[$key] ?? NULL;

							$h .= '<td class="quotation-page-price">';

								if($result !== NULL) {

									$h .= \util\TextUi::money($result['price'], precision: 2);

									if($range and CollectUi::hasPriceRange($result)) {
										$h .= '<div class="quotation-page-price-range">'.$this->getRange($result).'</div>';
									}

								} else {
									$h .= \util\TextUi::none();
								}

							$h .= '</td>';
							$h .= '<td class="quotation-page-count">'.(($result === NULL) ? '' : $result['n']).'</td>';

						}

					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * L'icône se comprend par la bande de chiffres qui dit « producteurs ». Le relevé national en
	 * est privé une fois son effectif purgé : il garde le mot.
	 *
	 * Chrome imprime la tête d'un tableau coupé entre deux pages sans ramener le symbole à la boite
	 * de l'icône : il le dessine à sa taille native de 16 px, qui descend sur le filet. Le viewBox
	 * posé sur l'icône elle-même l'y ramène. Il s'écrit en minuscules parce que attrs() change une
	 * majuscule en tiret, et le navigateur le lit viewBox dans un svg.
	 */
	private function getCountHeader(bool $icon): string {

		return '<th class="text-end quotation-page-count">'.($icon ? \Asset::icon('people', ['viewbox' => '0 0 16 16']) : s("Producteurs")).'</th>';

	}

	/**
	 * Les deux bornes d'une fourchette, qui ne s'imprime qu'à `CollectUi::hasPriceRange()`.
	 */
	private function getRange(array $result): string {
		return \util\TextUi::money($result['min'], precision: 2).' – '.\util\TextUi::money($result['max'], precision: 2);
	}

	/**
	 * Le tableau des zones mises en regard, sur le modèle de la variante « les deux ».
	 *
	 * Une zone peut ne pas publier le prix que l'autre publie : sa case de prix porte le tiret, et son
	 * effectif, qui annote le prix, ne s'écrit pas.
	 *
	 * La fourchette se lit sous le prix et non dans sa colonne comme à une zone : à quatre zones,
	 * quatre colonnes de plus ne tiennent pas dans la largeur d'une page.
	 */
	private function getZonesTable(\structure\Structure $eStructureCommunity, \Collection $cQuotation, array $zones, string $channel, bool $range): string {

		$h = '<table class="pdf-table-bordered quotation-page-table quotation-page-table-zones">';

			$h .= '<thead><tr>';
				$h .= '<th class="quotation-page-name">'.s("Produit").'</th>';
				$h .= '<th class="quotation-page-unit">'.s("Unité").'</th>';

				foreach($zones as $zone) {
					$h .= '<th class="text-end quotation-page-price">'.encode($this->getCollectAreaName($eStructureCommunity, $zone['area'])).'</th>';
					$h .= $this->getCountHeader(TRUE);
				}

			$h .= '</tr></thead>';

			$h .= '<tbody>';

				foreach($cQuotation as $quotationId => $eQuotation) {

					$h .= '<tr>';
						$h .= '<td class="quotation-page-name">'.encode($eQuotation['name']).'</td>';
						$h .= '<td class="quotation-page-unit">'.encode($eQuotation['unit']['singular']).'</td>';

						foreach($zones as $zone) {

							if($zone['cQuotation']->offsetExists($quotationId)) {

								$result = $zone['cQuotation'][$quotationId]['result'.$channel];

								$h .= '<td class="quotation-page-price">';
									$h .= \util\TextUi::money($result['price'], precision: 2);

									if($range and CollectUi::hasPriceRange($result)) {
										$h .= '<div class="quotation-page-price-range">'.$this->getRange($result).'</div>';
									}

								$h .= '</td>';
								$h .= '<td class="quotation-page-count">'.$result['n'].'</td>';

							} else {
								$h .= '<td class="quotation-page-price">'.\util\TextUi::none().'</td>';
								$h .= '<td class="quotation-page-count"></td>';
							}

						}

					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	private function getTable(\Collection $cQuotation, string $channel, bool $countIcon = FALSE): string {

		$h = '<table class="pdf-table-bordered quotation-page-table">';

			$h .= '<thead><tr>';
				$h .= '<th class="quotation-page-name">'.s("Produit").'</th>';
				$h .= '<th class="quotation-page-unit">'.s("Unité").'</th>';
				$h .= '<th class="text-end quotation-page-price">'.s("Prix").'</th>';
					$h .= '<th class="text-end quotation-page-range">'.s("Fourchette").'</th>';
				$h .= $this->getCountHeader($countIcon);
			$h .= '</tr></thead>';

			$h .= '<tbody>';

				foreach($cQuotation as $eQuotation) {

					$result = $eQuotation['result'.$channel];

					$h .= '<tr>';
						$h .= '<td class="quotation-page-name">'.encode($eQuotation['name']).'</td>';
						$h .= '<td class="quotation-page-unit">'.encode($eQuotation['unit']['singular']).'</td>';
						// La fourchette a sa propre colonne, et non plus une suite en petit
						// derrière le prix : accolés, les trois montants se lisaient comme un seul
						// bloc, et l'œil devait les redécouper à chaque ligne. En colonne, ils
						// s'alignent d'une ligne à l'autre et se comparent.
						$h .= '<td class="quotation-page-price">'.\util\TextUi::money($result['price'], precision: 2).'</td>';
						$h .= '<td class="quotation-page-range">'.(
							CollectUi::hasPriceRange($result) ?
								$this->getRange($result) :
								''
						).'</td>';
						$h .= '<td class="quotation-page-count">'.$result['n'].'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	private function getAreaName(string $area): string {

		return QuotationSetting::getCountries()[$area]
			?? QuotationSetting::getRegions()[$area]
			?? $area;

	}

	private function getOrganicName(string $organic): string {

		return match($organic) {
			Reference::YES => s("agriculture biologique"),
			Reference::NO => s("conventionnel"),
			default => s("tous modes de production"),
		};

	}

	/**
	 * Le lien de téléchargement, sous le titre des résultats.
	 */
	public static function getLink(\structure\Structure $eStructure, array $filters, ?string $label = NULL, string $btn = 'btn-outline-primary'): string {

		$url = fn(array $change) => self::getUrl($eStructure, $filters, $change);

		// Trois variantes et non un seul document : le circuit qu'on lit à l'écran n'est
		// pas toujours celui qu'on veut emporter, et « les deux » n'existe qu'ici — les
		// écrans ne montrent qu'un circuit à la fois.
		$h = '<a data-dropdown="bottom-end" class="btn '.$btn.' dropdown-toggle">'.\Asset::icon('file-pdf').' '.($label ?? s("Télécharger")).'</a>';

		$h .= '<div class="dropdown-list">';

			$h .= '<a href="'.$url(['type' => Reference::PRIVATE]).'" data-ajax-download data-waiter class="dropdown-item">'.s("Vente directe").' <span class="opacity-75">'.s("TTC").'</span></a>';
			$h .= '<a href="'.$url(['type' => Reference::PRO]).'" data-ajax-download data-waiter class="dropdown-item">'.s("Vente en magasin").' <span class="opacity-75">'.s("HT").'</span></a>';
			$h .= '<a href="'.$url(['both' => 1]).'" data-ajax-download data-waiter class="dropdown-item">'.s("Les deux").'</a>';

		$h .= '</div>';

		return $h;

	}

	private static function getUrl(\structure\Structure $eStructure, array $filters, array $change): string {

		// ⚠️ `$change` **à gauche** : `+` garde la clé de gauche, donc un `type` posé à
		// droite serait ignoré et les trois entrées du menu rendraient le même document.
		$query = array_filter(
			$change + ['area' => $filters['area'], 'organic' => $filters['organic'], 'type' => $filters['type']],
			fn($value) => $value !== NULL
		);

		return QuotationUi::url($eStructure).'/export?'.http_build_query($query);

	}

}
?>
