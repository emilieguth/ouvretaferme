<?php
namespace amap;

/**
 * Le bilan de l'année d'une AMAP (planche bilan-annee v3, validée le 05/12) : ce que l'AMAP a distribué
 * sur une période, producteur par producteur et mois par mois, puis ce que le produit sait de ses
 * adhérents, sans en nommer aucun. Les chiffres viennent de `ReviewLib::get()`.
 */
class ReviewUi {

	/** Les tons des parts d'un anneau, dans l'ordre des tranches : la gamme de l'AMAP, du plus fort au plus clair, puis le gris d'une part hors gamme. */
	private const TONES = ['amap', 'amap-neutral', 'border', 'muted'];

	/** Le nombre de cartes de producteurs que la deuxième page du PDF porte avec les adhérents. */
	private const PRODUCERS_PAGE_2 = 6;

	public function __construct() {
		\Asset::css('amap', 'review.css');
	}

	public static function url(\structure\Structure $eStructure, ?string $startAt = NULL, ?string $endAt = NULL): string {
		return '/ferme/'.$eStructure['id'].'/bilan'.(($startAt === NULL) ? '' : '?'.http_build_query(['startAt' => $startAt, 'endAt' => $endAt]));
	}

	public static function urlPdf(\structure\Structure $eStructure, string $startAt, string $endAt): string {
		return '/amap/review:pdf?'.http_build_query(['id' => $eStructure['id'], 'startAt' => $startAt, 'endAt' => $endAt]);
	}

	public static function getPdfFilename(string $startAt, string $endAt): string {
		return s("bilan-{start}-{end}", ['start' => $startAt, 'end' => $endAt]).'.pdf';
	}

	public static function urlPeriod(\structure\Structure $eStructure, string $startAt, string $endAt): string {
		return '/amap/review:period?'.http_build_query(['id' => $eStructure['id'], 'startAt' => $startAt, 'endAt' => $endAt]);
	}

	/** « Du 2 avril au 26 novembre 2026 », l'année du premier jour écrite seulement quand elle diffère. */
	public static function getPeriodLabel(string $startAt, string $endAt): string {

		$start = (substr($startAt, 0, 4) === substr($endAt, 0, 4))
			? \util\DateUi::textual($startAt, \util\DateUi::DAY_MONTH)
			: \util\DateUi::textual($startAt, \util\DateUi::DATE);

		return s("Du {start} au {end}", ['start' => $start, 'end' => \util\DateUi::textual($endAt, \util\DateUi::DATE)]);

	}

	public function getHeader(\structure\Structure $eStructure, array $review, int $level = 1): string {

		$tools = '<a href="'.self::urlPeriod($eStructure, $review['startAt'], $review['endAt']).'" class="btn btn-color-primary">'.\main\DesignUi::getGestureLabel('calendar-range', s("Changer la période")).'</a>';

		$create = '';

		if($review['distributions'] > 0) {
			$create = '<a href="'.self::urlPdf($eStructure, $review['startAt'], $review['endAt']).'" data-ajax-download data-waiter class="btn btn-primary">'.\main\DesignUi::getGestureLabel('file-pdf', s("Télécharger le PDF")).'</a>';
		}

		return \main\DesignUi::getPageHeader(
			s("Bilan de l'année"),
			self::getPeriodLabel($review['startAt'], $review['endAt']),
			back: DistributionUi::urlList($eStructure),
			tools: $tools,
			create: $create,
			backLabel: s("Distributions"),
			level: $level
		);

	}

	public function getScreen(array $review): string {

		$h = '<div class="amap-review">';

			$h .= $this->getFigures($review);

			if($review['distributions'] === 0) {
				$h .= '<div class="util-empty">'.s("L'AMAP n'a tenu aucune distribution entre ces deux dates.").'</div>';
			} else {

				$h .= \main\DesignUi::getTitle('h3', s("Mois par mois"));
				$h .= '<div class="util-card mb-2">';
					$h .= '<h4>'.s("Commandes distribuées").'</h4>';
					$h .= self::getBars($review['ordersByMonth'], $review['monthsHeld'], '4rem', legend: TRUE);
				$h .= '</div>';

			}

			$h .= $this->getProducers($review);
			$h .= $this->getCustomers($review);

		$h .= '</div>';

		return $h;

	}

	private function getFigures(array $review): string {

		$figures = [
			\main\DesignUi::getFigure(\util\TextUi::number($review['distributions']), p("distribution", "distributions", $review['distributions'])),
			\main\DesignUi::getFigure(\util\TextUi::number($review['cProducer']->count()), p("producteur", "producteurs", $review['cProducer']->count())),
			\main\DesignUi::getFigure(\util\TextUi::number($review['orders']), p("commande distribuée", "commandes distribuées", $review['orders'])),
			\main\DesignUi::getFigure(\util\TextUi::money($review['amount'], precision: 0), s("engagés par les adhérents")),
			\main\DesignUi::getFigure(\util\TextUi::number($review['customers']), p("adhérent a reçu une commande", "adhérents ont reçu une commande", $review['customers'])),
		];

		return \main\DesignUi::getFigures($figures, 'mb-2');

	}

	/**
	 * Des barres mois par mois à l'échelle de la série, le mois le plus chargé en haut. Un mois sans distribution
	 * n'a pas de barre mais la hachure d'absence, et `$legend` la nomme sous le graphique quand il y en a un.
	 */
	public static function getBars(array $values, array $monthsHeld, string $height, bool $initials = FALSE, bool $legend = FALSE): string {

		$max = max([1, ...$values]);

		$h = '<div class="util-bars-max">'.\util\TextUi::number(max($values)).'</div>';
		$h .= '<div class="util-bars amap-review-bars" style="--bars: '.count($values).'; --bars-height: '.$height.'">';

			foreach($values as $month => $value) {

				if(isset($monthsHeld[$month])) {
					$h .= '<div style="--bar: '.round($value / $max, 3).'"></div>';
				} else {
					$h .= '<div class="is-absent"></div>';
				}

			}

		$h .= '</div>';

		$h .= '<div class="util-bars-axis" style="--bars: '.count($values).'">';
			foreach(array_keys($values) as $month) {
				$number = (int)substr($month, 5, 2);
				$h .= '<span>'.($initials ? mb_strtoupper(mb_substr(\util\DateUi::getMonthName($number), 0, 1)) : \util\DateUi::monthShort($number)).'</span>';
			}
		$h .= '</div>';

		if($legend and count($monthsHeld) < count($values)) {
			$h .= \main\DesignUi::getLegend([\main\DesignUi::getLegendItem(s("pas de distribution"), \main\DesignUi::getLegendMark('util-legend-mark-absent'))], class: 'mt-1');
		}

		return $h;

	}

	private function getProducers(array $review): string {

		if($review['cProducer']->empty()) {
			return '';
		}

		$h = \main\DesignUi::getTitle('h3', s("Les producteurs").' '.\main\DesignUi::getCounter($review['cProducer']->count()));

		$h .= '<div class="util-cards util-cards-3 mb-2">';
			foreach($review['cProducer'] as $eProducer) {
				$h .= $this->getProducer($eProducer, $review['monthsHeld']);
			}
		$h .= '</div>';

		return $h;

	}

	/** La carte d'un producteur, que le PDF resserre en quatre colonnes avec l'initiale des mois. */
	private function getProducer(Producer $eProducer, array $monthsHeld, bool $pdf = FALSE): string {

		[$value, $label] = $pdf ? ['pdf-figure-value', 'pdf-figure-label'] : ['util-figure-value', 'util-figure-label'];

		$h = '<div class="util-card amap-review-producer">';

			$h .= '<div class="util-card-title">'.ProducerUi::getVignette($eProducer['producer'], strong: TRUE).'</div>';

			if($eProducer['contracts'] !== []) {
				$h .= '<div class="util-annotation">'.encode(implode(' · ', $eProducer['contracts'])).'</div>';
			}

			if($eProducer['distributions'] === 1 and ($eProducer['firstAt'] !== NULL or $eProducer['lastAt'] !== NULL)) {
				$h .= '<div class="util-annotation">'.s("Une seule distribution, le {value}", \util\DateUi::numeric($eProducer['firstAt'] ?? $eProducer['lastAt'], \util\DateUi::DATE)).'</div>';
			} else if($eProducer['firstAt'] !== NULL and $eProducer['lastAt'] !== NULL) {
				$h .= '<div class="util-annotation">'.s("Distribue du {from} au {to}", ['from' => \util\DateUi::numeric($eProducer['firstAt'], \util\DateUi::DATE), 'to' => \util\DateUi::numeric($eProducer['lastAt'], \util\DateUi::DATE)]).'</div>';
			} else if($eProducer['firstAt'] !== NULL) {
				$h .= '<div class="util-annotation">'.s("Première distribution le {value}", \util\DateUi::numeric($eProducer['firstAt'], \util\DateUi::DATE)).'</div>';
			} else if($eProducer['lastAt'] !== NULL) {
				$h .= '<div class="util-annotation">'.s("Dernière distribution le {value}", \util\DateUi::numeric($eProducer['lastAt'], \util\DateUi::DATE)).'</div>';
			}

			$h .= '<div class="util-card-figures mt-1 mb-1">';
				$h .= '<div class="util-card-figure"><div class="'.$value.'">'.\util\TextUi::number($eProducer['orders']).'</div><div class="'.$label.'">'.p("commande", "commandes", $eProducer['orders']).'</div></div>';
				$h .= '<div class="util-card-figure"><div class="'.$value.'">'.\util\TextUi::money($eProducer['amount'], precision: 0).'</div><div class="'.$label.'">'.s("engagés").'</div></div>';
			$h .= '</div>';

			$h .= '<div class="amap-review-producer-bars">'.self::getBars($eProducer['ordersByMonth'], $monthsHeld, '1.75rem', initials: $pdf).'</div>';

		$h .= '</div>';

		return $h;

	}

	private function getCustomers(array $review): string {

		if($review['members'] === 0) {
			return '';
		}

		$h = \main\DesignUi::getTitle('h3', s("Les adhérents").' '.\main\DesignUi::getCounter($review['members']));

		[$items, $extra] = $this->getCustomersFigures($review);

		$line = fn(array $figures) => array_map(fn($figure) => \main\DesignUi::getFiguresLineItem(...$figure), $figures);

		// Ce qui n'existe que quand c'est vrai passe sur une seconde ligne : cinq chiffres sur une seule débordent à 360 px.
		$h .= '<div class="amap-review-lines">';
			$h .= \main\DesignUi::getFiguresLine($line($items), layout: 'card');
			if($extra !== []) {
				$h .= \main\DesignUi::getFiguresLine($line($extra), 'mt-1', 'card');
			}
		$h .= '</div>';

		$h .= '<div class="util-cards util-cards-3 mt-1">';

			$h .= '<div class="util-card"><h4>'.s("Ancienneté").'</h4>'.self::getRing($this->getSeniorityParts($review)).'</div>';
			$h .= '<div class="util-card"><h4>'.s("Contrats par adhérent").'</h4>'.self::getRing($this->getContractsParts($review)).'</div>';

			if($review['duties'] !== NULL) {
				$h .= '<div class="util-card"><h4>'.s("Les permanences").'</h4>'.$this->getDuties($review['duties']).'</div>';
			}

		$h .= '</div>';

		$h .= $this->getByContract($review['customersByContract']);

		return $h;

	}

	/**
	 * Les chiffres des adhérents en paires [valeur, libellé] : les mouvements de la période, puis ce qui n'existe que
	 * quand c'est vrai, que l'écran pose sur une seconde ligne.
	 *
	 * @return array{0: list<array{string, string}>, 1: list<array{string, string}>}
	 */
	private function getCustomersFigures(array $review): array {

		$items = [
			[\util\TextUi::number($review['customers']), p("adhérent a reçu une commande", "adhérents ont reçu une commande", $review['customers'])],
			[\util\TextUi::number($review['customersNew']), p("nouvel adhérent", "nouveaux adhérents", $review['customersNew'])],
		];

		if($review['customersLeft'] !== NULL) {
			$items[] = [\util\TextUi::number($review['customersLeft']), p("adhésion non renouvelée", "adhésions non renouvelées", $review['customersLeft'])];
		}

		$extra = [];

		if($review['shared'] > 0) {
			$extra[] = [\util\TextUi::number($review['shared']), p("commande partagée entre deux adhérents", "commandes partagées entre deux adhérents", $review['shared'])];
		}

		if($review['waiting'] > 0) {
			$extra[] = [\util\TextUi::number($review['waiting']), s("en liste d'attente au {value}", \util\DateUi::textual($review['endAt'], \util\DateUi::DATE))];
		}

		return [$items, $extra];

	}

	private function getSeniorityParts(array $review): array {
		return [
			[s("Première année"), $review['seniority'][0]],
			[s("2 à 4 ans"), $review['seniority'][1]],
			[s("5 ans et plus"), $review['seniority'][2]],
		];
	}

	/** Un adhérent sans contrat n'existe qu'avec la fonction Adhésions : sa part ne s'affiche qu'avec elle. */
	private function getContractsParts(array $review): array {

		$parts = [
			[s("1 contrat"), $review['contractsByCustomer'][0]],
			[s("2 ou 3 contrats"), $review['contractsByCustomer'][1]],
			[s("4 contrats ou plus"), $review['contractsByCustomer'][2]],
		];

		if($review['membership']) {
			$parts[] = [s("Aucun contrat"), $review['contractsByCustomer'][3]];
		}

		return $parts;

	}

	/** L'anneau et sa légende chiffrée, une part par tranche, une tranche vide comprise. */
	public static function getRing(array $parts, string $size = '5rem'): string {

		$total = max(1, array_sum(array_column($parts, 1)));

		$ring = [];
		$legend = [];

		foreach($parts as $position => [$label, $value]) {
			$ring[] = [round(100 * $value / $total, 2), self::TONES[$position]];
			$legend[] = \main\DesignUi::getLegendItem('<b>'.\util\TextUi::number($value).'</b>&nbsp;'.$label, \main\DesignUi::getLegendMark('amap-review-tone-'.$position));
		}

		return '<div class="amap-review-ring">'.\main\DesignUi::getRing($ring, $size).\main\DesignUi::getLegend($legend, column: TRUE).'</div>';

	}

	private function getDuties(array $duties, bool $pdf = FALSE): string {

		[$value, $label] = $pdf ? ['pdf-figure-value', 'pdf-figure-label'] : ['util-figure-value', 'util-figure-label'];

		$h = '<div class="'.$value.'">'.\util\TextUi::number($duties['held']).'</div>';
		$h .= '<div class="'.$label.' mb-1">'.p("permanence tenue", "permanences tenues", $duties['held']).'</div>';

		// Les adhérents que le bureau dispense ne doivent rien à la charte : ils sortent du compte, et la phrase
		// dit combien (`ReviewLib::getDuties()`).
		if($duties['required'] !== NULL) {

			$record = p("<b>{fulfilled}</b> sur {customers} a tenu les {value} permanences de la charte", "<b>{fulfilled}</b> sur {customers} ont tenu les {value} permanences de la charte", $duties['fulfilled'], ['fulfilled' => \util\TextUi::number($duties['fulfilled']), 'customers' => \util\TextUi::number($duties['liable']), 'value' => $duties['required']]);

			if($duties['exempt'] > 0) {
				$record .= ', '.p("{value} en est dispensé", "{value} en sont dispensés", $duties['exempt']);
			}

			$h .= '<div class="util-annotation mb-1">'.$record.'</div>';

			if($duties['liable'] > 0) {
				$h .= '<div class="util-progress"><div class="util-progress-part amap-review-part" style="width: '.round(100 * $duties['fulfilled'] / $duties['liable'], 1).'%"></div></div>';
			}

		}

		return $h;

	}

	private function getByContract(array $byContract): string {

		if($byContract === []) {
			return '';
		}

		$max = max(array_column($byContract, 1));

		$h = '<h4>'.s("Adhérents par contrat").'</h4>';

		foreach($byContract as [$name, $customers]) {
			$h .= \main\DesignUi::getShareRow(encode($name), \util\TextUi::number($customers), parts: [[$customers, ['color' => 'var(--amap)']]], total: $max);
		}

		return \main\DesignUi::getShare($h, inline: TRUE, class: 'util-card mt-1');

	}

	/**
	 * Le PDF que le bureau partage (planche bilan-annee v3) : une couverture avec le nom de l'AMAP, les chiffres forts
	 * et les producteurs nommés, puis le détail. Chaque page tient ses 277 mm, la hauteur d'une A4 entre les marges de
	 * `PdfUi::getPage()`, et porte son pied et son numéro : la mise en page est fixe, son nombre de pages se sait ici.
	 * Au-delà de `PRODUCERS_PAGE_2` producteurs, leurs cartes remplissent la deuxième page et les adhérents passent à
	 * la troisième.
	 */
	public function getPdf(\structure\Structure $eStructure, array $review): string {

		$pages = [$this->getPdfCover($eStructure, $review)];

		if($review['distributions'] > 0) {

			if($review['cProducer']->count() > self::PRODUCERS_PAGE_2) {
				$pages[] = $this->getPdfProducers($review);
				$pages[] = $this->getPdfCustomers($review);
			} else {
				$pages[] = $this->getPdfProducers($review).$this->getPdfCustomers($review);
			}

		}

		$note = s("Bilan de l'année au {value}", \util\DateUi::textual($review['endAt'], \util\DateUi::DATE));

		$h = \main\PdfUi::getPage();

		foreach($pages as $position => $page) {
			$h .= '<div class="pdf-page">';
				$h .= $page;
				$h .= \main\PdfUi::getFooter($eStructure, $note, s("{position} / {count}", ['position' => $position + 1, 'count' => count($pages)]));
			$h .= '</div>';
		}

		return $h;

	}

	private function getPdfCover(\structure\Structure $eStructure, array $review): string {

		$startYear = substr($review['startAt'], 0, 4);
		$endYear = substr($review['endAt'], 0, 4);

		$h = \main\PdfUi::getHeader();

		$h .= '<div class="pdf-title-cover">';
			$h .= \main\PdfUi::getTitle($eStructure['name']."\n".(($startYear === $endYear) ? $endYear : $startYear.'-'.$endYear), s("Bilan de l'année").' · '.self::getPeriodLabel($review['startAt'], $review['endAt']));
		$h .= '</div>';

		$figures = [
			[\util\TextUi::number($review['distributions']), p("distribution", "distributions", $review['distributions'])],
			[\util\TextUi::number($review['cProducer']->count()), p("producteur", "producteurs", $review['cProducer']->count())],
			[\util\TextUi::number($review['orders']), p("commande distribuée", "commandes distribuées", $review['orders'])],
			[\util\TextUi::money($review['amount'], precision: 0), s("engagés par les adhérents")],
			[\util\TextUi::number($review['customers']), p("adhérent a reçu une commande", "adhérents ont reçu une commande", $review['customers'])],
		];

		if($review['customersNew'] > 0) {
			$figures[] = [\util\TextUi::number($review['customersNew']), p("nouvel adhérent", "nouveaux adhérents", $review['customersNew'])];
		}

		$h .= \main\PdfUi::getFigures($figures);

		if($review['cProducer']->notEmpty()) {

			$h .= '<h3>'.p("Le producteur de l'année", "Les producteurs de l'année", $review['cProducer']->count()).'</h3>';

			$h .= '<div class="pdf-grid-2">';
				foreach($review['cProducer'] as $eProducer) {
					$h .= '<div class="amap-review-pdf-name">';
						$h .= ProducerUi::getVignette($eProducer['producer'], strong: TRUE);
						if($eProducer['contracts'] !== []) {
							$h .= '<div class="pdf-figure-annotation">'.encode(implode(', ', $eProducer['contracts'])).'</div>';
						}
					$h .= '</div>';
				}
			$h .= '</div>';

		}

		return $h;

	}

	private function getPdfProducers(array $review): string {

		$h = '<h3>'.s("Commandes distribuées, mois par mois").'</h3>';
		$h .= '<div class="amap-review-pdf-bars">'.self::getBars($review['ordersByMonth'], $review['monthsHeld'], '18mm', legend: TRUE).'</div>';

		$h .= '<h3>'.s("Les producteurs").'</h3>';
		$h .= '<div class="pdf-grid-4 amap-review-pdf-producers">';
			foreach($review['cProducer'] as $eProducer) {
				$h .= $this->getProducer($eProducer, $review['monthsHeld'], pdf: TRUE);
			}
		$h .= '</div>';

		return $h;

	}

	private function getPdfCustomers(array $review): string {

		if($review['members'] === 0) {
			return '';
		}

		[$items, $extra] = $this->getCustomersFigures($review);

		$h = '<h3>'.s("Les adhérents").'</h3>';
		$h .= \main\PdfUi::getFigures([...$items, ...$extra]);

		$h .= '<div class="pdf-grid-3">';
			$h .= '<div><h4>'.s("Ancienneté").'</h4>'.self::getRing($this->getSeniorityParts($review), '18mm').'</div>';
			$h .= '<div><h4>'.s("Contrats par adhérent").'</h4>'.self::getRing($this->getContractsParts($review), '18mm').'</div>';
			if($review['duties'] !== NULL) {
				$h .= '<div><h4>'.s("Les permanences").'</h4>'.$this->getDuties($review['duties'], pdf: TRUE).'</div>';
			}
		$h .= '</div>';

		$h .= $this->getByContract($review['customersByContract']);

		return $h;

	}

	/**
	 * Le panneau « Changer la période » : deux bornes, que la page reprend dans son adresse. Le contrôle est celui
	 * de l'export du bilan (`BalanceLib::checkPeriod()`), sous ses messages.
	 */
	public function getPeriod(\structure\Structure $eStructure, string $startAt, string $endAt): \Panel {

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax('/amap/review:doPeriod?id='.$eStructure['id'], ['method' => 'get', 'class' => 'panel-dialog']);

		$period = $form->inputGroup(
			$form->addon(s("Du")).
			$form->date('startAt', $startAt).
			$form->addon(s("au")).
			$form->date('endAt', $endAt)
		);

		$h = $form->group(s("Période"), $period, ['data-wrapper' => 'startAt endAt']);
		$h .= $form->group(content: $form->submit(s("Afficher le bilan")));

		return new \Panel(
			id: 'panel-amap-review-period',
			title: s("Changer la période"),
			dialogOpen: $dialogOpen,
			dialogClose: $form->close(),
			body: $h
		);

	}

}
?>
