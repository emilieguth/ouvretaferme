<?php
namespace quotation;

/**
 * Le tableau des cotations arrêtées.
 *
 * Une méthode par cellule, chacune rendant sa cellule complète : avec sept
 * colonnes et quatre conditions (publiée, hors saison, contributeur, avec ou
 * sans fourchette), une méthode par ligne deviendrait une
 * forêt de conditions autour de fragments de balisage, et c'est là qu'on casse
 * une fermeture. Un état vide se réduit ici à une cellule vide.
 */
class TableUi {

	const POSITION_SCALE = 0.40;

	public function __construct() {
		\Asset::css('quotation', 'quotation.css');
		\Asset::js('quotation', 'quotation.js');
	}

	/**
	 * Un tableau par filière, dans l'ordre du référentiel.
	 */
	public function getTable(\structure\Structure $eStructure, \Collection $cQuotation, \Collection $cSectorAll, array $filters, \Search $search, bool $contributor, ?int $norm): string {

		if($cQuotation->empty()) {
			return '<div class="util-empty">'.s("Aucune cotation ne correspond à cette recherche.").'</div>';
		}

		$h = ($contributor === FALSE) ? new PanelUi()->getUnlock($eStructure) : '';

		$h .= $this->getConfidenceNotice($norm);

		$channel = ($filters['type'] === Reference::PRO) ? 'Pro' : 'Private';

		foreach($cSectorAll as $eSector) {

			$cSector = $cQuotation->find(fn(Quotation $eQuotation) => $eQuotation['sector']->is($eSector));

			if($cSector->empty()) {
				continue;
			}

			$h .= $this->getSector($eStructure, $cSector, $eSector, $filters, $search, $channel, $contributor, $norm);

		}

		return $h;

	}

	private function getSector(\structure\Structure $eStructure, \Collection $cQuotation, Sector $eSector, array $filters, \Search $search, string $channel, bool $contributor, ?int $norm): string {

		$sector = $eSector['id'];

		// Hors saison d'un côté, le reste de l'autre : les premières se replient en bas
		// du tableau avec leur dernier prix connu, elles n'ont ni variation ni écart.
		$cQuotationSeason = $cQuotation->find(fn(Quotation $eQuotation) => $eQuotation['offSeason'] === FALSE);
		$cQuotationOffSeason = $cQuotation->find(fn(Quotation $eQuotation) => $eQuotation['offSeason']);

		$published = 0;

		foreach($cQuotationSeason as $eQuotation) {
			$published += (int)($eQuotation['result'.$channel] !== NULL);
		}

		// Une recherche déplie tout : elle a déjà retranché la liste, et laisser une
		// cotation trouvée derrière un repli ferait mentir le compte affiché — « 12
		// sur 146 » au-dessus d'un tableau qui en montre onze.
		$open = (($filters['search'] ?? '') !== '' or in_array($sector, $filters['open'], TRUE));

		$h = '<div class="quotation-sector">';

			// Le compte des publiées est accolé au titre : il parle de cette filière-là,
			// et il annonce la hauteur du tableau qui suit.
			$h .= '<div class="quotation-sector-head">';
				$h .= '<h2>'.SectorUi::getLabel($eSector).' '.\main\DesignUi::getCounter($published).'</h2>';
			$h .= '</div>';

			// `util-table` et non `table` : les sept colonnes ne tiennent pas sous 992px,
			// et une grille sait replier une ligne sur deux rangs là où un tableau ne
			// sait que déborder.
			$h .= '<div class="util-table util-table-even util-table-hover util-table-sticky util-table-plain quotation-table'.$this->getVariant($filters).($open ? '' : ' is-folded').'">';

				$h .= $this->getHead($eStructure, $filters, $search);

				foreach($cQuotationSeason as $eQuotation) {
					$h .= $this->getRow($eStructure, $eQuotation, $filters, $channel, $contributor, $norm, FALSE);
				}

				if($cQuotationOffSeason->notEmpty()) {

					$h .= $this->getFold($cQuotationOffSeason->count(), $sector);

					foreach($cQuotationOffSeason as $eQuotation) {
						$h .= $this->getRow($eStructure, $eQuotation, $filters, $channel, $contributor, $norm, TRUE);
					}

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le contenu de la cellule du nom, précédé de la vignette de l'espèce. Chaque ligne porte la sienne, en tête de
	 * la grille et dans les tableaux qui rendent les mêmes cotations (onglet Cotations d'un réseau, saisie des prix,
	 * contribution publique, mercuriale publiée, tableaux des régions) : le même objet visuel partout, dupliqué, une
	 * copie suivrait la prochaine évolution et les autres non. Une cotation sans espèce garde la place de l'image
	 * vide (`getVignetteBlank()`) : tous les noms de la grille partent du même bord. `$tag` est la balise qui
	 * enveloppe la vignette et le contenu, `span` dans une cellule qui n'admet pas de bloc.
	 */
	public static function getVignette(Quotation $eQuotation, string $content, string $tag = 'div'): string {

		$image = $eQuotation['plant']->notEmpty() ? \plant\PlantUi::getVignette($eQuotation['plant'], '1.5rem') : self::getVignetteBlank($tag);

		return \main\DesignUi::getVignette($tag, $image, '<'.$tag.' class="quotation-table-subject">'.$content.'</'.$tag.'>');

	}

	/**
	 * La place d'une vignette, vide, pour un nom qui n'a pas d'image.
	 */
	private static function getVignetteBlank(string $tag): string {
		return '<'.$tag.' class="quotation-table-blank"></'.$tag.'>';
	}

	/**
	 * La zone d'une colonne, sous sa forme courte.
	 *
	 * L'en-tête est en capitales sur des pistes fixes : un nom entier s'y empile sur plusieurs
	 * lignes dès une vingtaine de signes. Le titre du groupe et la liste du déroulant de région
	 * nomment la zone en entier.
	 *
	 * ⚠️ La zone d'un groupe **est son identifiant** : elle se reconnaît à la structure de
	 * l'écran et non à `QuotationSetting::getLevel()`, qui prend un identifiant court pour
	 * un département.
	 */
	private function getAreaLabel(\structure\Structure $eStructure, ?string $area): string {

		if($area === NULL) {
			return '';
		}

		return ((string)$eStructure['id'] === $area)
			? s("Réseau")
			: QuotationSetting::getAreaShortName($area);

	}

	private function getHead(\structure\Structure $eStructure, array $filters, \Search $search): string {

		$taxes = ($filters['type'] === Reference::PRO) ? s("HT") : s("TTC");
		$locked = ($filters['contributor'] ?? TRUE) ? '' : ' is-muted';

		$h = '<div class="util-table-head'.(($filters['mine'] ?? FALSE) ? ' hide-md-down' : '').'">';

			// Deux colonnes de prix, jamais interchangeables : celle du pays porte le tri
			// — c'est la médiane de référence —, celle de la région se lit à côté. La zone
			// nomme la colonne, l'assiette la précise sur une seconde ligne : mise à la
			// suite, elle se lisait comme une partie du nom de la région.
			$taxesLine = '<div class="quotation-table-taxes">'.s("Prix {value}", $taxes).'</div>';

			$h .= '<div class="quotation-table-plant">'.$search->linkSort('name', s("Produit")).'</div>';

			if($filters['mine'] ?? FALSE) {
				$h .= '<div class="quotation-table-own text-end">'.s("Moi").$taxesLine.'</div>';
			}

			// Sans tri : les deux colonnes de prix se lisent l'une contre l'autre, dans
			// l'ordre du référentiel qui groupe les déclinaisons d'une même espèce. Trier
			// par prix cassait ce groupement pour classer des choux avec des tomates.
			$h .= '<div class="quotation-table-price text-end">'.$this->getAreaLabel($eStructure, $filters['area']).$taxesLine.'</div>';

			if(($filters['region'] ?? NULL) !== NULL) {
				$h .= '<div class="quotation-table-region text-end">'.$this->getRegionChoice($eStructure, $filters).$taxesLine.'</div>';
			}
			// La variation compare deux arrêtés : tant qu'il n'y a pas assez de
			// profondeur d'historique pour qu'elle veuille dire quelque chose, la
			// colonne reste éteinte plutôt que d'afficher un « nouveau » partout.
			if(FEATURE_QUOTATION_VARIATION !== FALSE) {
				$h .= '<div class="quotation-table-evolution text-end">'.$search->linkSort('evolution', s("Variation")).'</div>';
			}

			// Les trois colonnes se rapportent à la base choisie plus haut, et rien ne le
			// disait : sur « Auvergne », une position et un écart sans zone se lisaient
			// comme nationaux, à côté de deux colonnes de prix qui nomment la leur.
			$baseLine = '<div class="quotation-table-taxes">'.$this->getAreaLabel(
				$eStructure,
				((($filters['level'] ?? NULL) === \structure\Member::REGION) and ($filters['region'] ?? NULL) !== NULL) ? $filters['region'] : $filters['area']
			).'</div>';

			$h .= '<div class="quotation-table-position text-end'.$locked.'">'.s("Votre position").$baseLine.'</div>';
			$sortDeviation = ($filters['contributor'] ?? TRUE) ? $search->linkSort('deviation', s("Votre écart")) : s("Votre écart");

			$h .= '<div class="quotation-table-deviation text-end'.$locked.'">'.$sortDeviation.$baseLine.'</div>';
			$h .= '<div class="quotation-table-structures text-end">'.$search->linkSort('structures', s("Producteurs")).$baseLine.'</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La bascule des hors-saison.
	 *
	 * Les lignes sont toujours rendues et la bascule se fait sans requête : une
	 * navigation remontait l'écran en haut de page, loin du repli qu'on venait
	 * d'ouvrir. L'état reste dans l'URL (`QuotationFold`), pour qu'un lien partagé
	 * ou une page rechargée montre ce qu'on regardait.
	 */
	private function getFold(int $total, int $sector): string {

		$h = '<div class="quotation-table-fold">';
			$h .= '<button type="button" class="btn btn-sm btn-outline-primary quotation-fold" data-sector="'.$sector.'">';
				$h .= '<span class="quotation-fold-chevron">'.\Asset::icon('chevron-right').'</span> ';
				$h .= p("{value} prix hors saison", "{value} prix hors saison", $total);
			$h .= '</button>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La variante de grille, d'après les deux colonnes optionnelles.
	 *
	 * Les largeurs restent dans la feuille de style : quatre combinaisons, quatre
	 * `grid-template-columns`. Les composer en PHP aurait mis les mesures de la
	 * mise en page dans le rendu, où personne ne va les chercher.
	 */
	private function getVariant(array $filters): string {

		return (FEATURE_QUOTATION_VARIATION ? ' is-evolution' : '').
			(($filters['region'] ?? NULL) === NULL ? '' : ' is-region').
			(($filters['mine'] ?? FALSE) ? ' is-own' : '');

	}

	/**
	 * Une ligne. En mode replié, les chiffres sont ceux du dernier arrêté connu.
	 */
	private function getRow(\structure\Structure $eStructure, Quotation $eQuotation, array $filters, string $channel, bool $contributor, ?int $norm, bool $stale): string {

		$result = $stale ? ($eQuotation['last'] ?? NULL) : $eQuotation['result'.$channel];

		$h = '<div class="util-table-row quotation-table-row'.($result === NULL ? ' is-empty' : '').($stale ? ' is-stale' : '').'">';

			$h .= $this->getNameCell($eStructure, $eQuotation, $filters, $result, $stale, $contributor);

			if($result === NULL) {

				// De la deuxième piste jusqu'au bout : le pendant du `colspan`, sans avoir
				// à recompter les colonnes optionnelles. Pas de cellule de producteurs —
				// il n'y en a pas assez pour publier, c'est ce que la phrase dit déjà, et
				// un tiret de plus derrière elle ne fait que répéter l'absence.
				$h .= '<div class="quotation-table-reason">'.$this->getReason($eQuotation).'</div>';

				return $h.'</div>';

			}

			if($filters['mine'] ?? FALSE) {
				$h .= $this->getOwnCell($eQuotation, $channel);
			}

			$h .= $this->getPriceCell($eStructure, $eQuotation, $result, $norm, $filters, $contributor);

			if(($filters['region'] ?? NULL) !== NULL) {
				$h .= $this->getRegionCell($eStructure, $eQuotation, $channel, $filters, $norm, $contributor);
			}

			// Les cellules qui suivent la région sont les dernières de la ligne : les taire
			// laisse leurs colonnes vides au bureau sans décaler les autres, et retire au
			// téléphone le rang qu'elles occupent.
			if($stale and $this->isStaleSilent($eQuotation, $contributor)) {
				return $h.'</div>';
			}

			if(FEATURE_QUOTATION_VARIATION !== FALSE) {
				$h .= $this->getEvolutionCell($eQuotation, $channel, $stale);
			}
			$h .= $this->getPositionCell($eQuotation, $contributor);
			$h .= $this->getDeviationCell($eQuotation, $contributor);
			$h .= $this->getStructuresCell($eQuotation, $result);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une ligne hors saison dont la variation, la position, l'écart et les producteurs ne
	 * rendraient chacun qu'un tiret. La variation n'en rend jamais d'autre hors saison, et
	 * les trois autres suivent les conditions de leur cellule. La réserve
	 * d'un lecteur qui ne contribue pas reste affichée : elle dit ce qu'il gagnerait.
	 */
	private function isStaleSilent(Quotation $eQuotation, bool $contributor): bool {

		if($contributor === FALSE) {
			return FALSE;
		}

		return (
			($eQuotation['deviation'] ?? NULL) === NULL and
			($eQuotation['reference']['n'] ?? NULL) === NULL
		);

	}

	private function getNameCell(\structure\Structure $eStructure, Quotation $eQuotation, array $filters, ?array $result, bool $stale, bool $contributor): string {

		// Même forme que sur l'écran de saisie : le nom et son unité sur une ligne,
		// l'unité en gris.
		$name = encode($eQuotation['name']);

		$h = '<div class="quotation-table-plant">';
			$cell = '<div class="quotation-table-name">';

				// Le nom porte déjà l'espèce — « Betterave botte », « Tomate cerise » —
				// contrairement à la maquette qui séparait l'espèce de sa déclinaison.
				// L'afficher deux fois donnait « Ail Ail ».
				// Le détail d'une cotation — l'historique, les zones, la fourchette — fait
				// partie de ce que la réciprocité rend : qui ne transmet pas ses prix lit la
				// médiane, pas ce qu'il y a derrière. Le nom reste affiché, il cesse
				// seulement d'être une porte.
				$cell .= ($result === NULL or $contributor === FALSE) ?
					'<span>'.$name.'</span>' :
					'<a href="'.ResultUi::url($eStructure, $filters, ['quotation' => $eQuotation['id']]).'">'.$name.'</a>';

				$cell .= ' <span class="quotation-table-unit">'.s("par {unit}", ['unit' => encode($eQuotation['unit']['singular'])]).'</span>';

			$cell .= '</div>';

			// Hors saison, la date du dernier prix passe sous le nom plutôt qu'à la place de
			// l'unité : deux cotations du même nom ne se distinguent que par elle
			// (« Concombre par kg », « Concombre par pièce »). À la suite du nom, elle
			// étalerait la ligne sur trois rangs au téléphone.
			if($stale and $result !== NULL) {
				$cell .= '<div class="util-annotation">'.s("dernier prix le {date}", ['date' => \util\DateUi::numeric($result['date'])]).'</div>';
			}
			$h .= self::getVignette($eQuotation, $cell);
		$h .= '</div>';

		return $h;

	}

	private function getPriceCell(\structure\Structure $eStructure, Quotation $eQuotation, array $result, ?int $norm, array $filters, bool $contributor): string {

		$confidence = QuotationSetting::getConfidenceLevel($result['confidence'] ?? NULL);

		$h = '<div class="quotation-table-price text-end">';

			$h .= $this->getLabel(s("Prix"));
			$h .= $this->getPriceLink($eStructure, $eQuotation, $filters, $filters['area'], $result['price'], $contributor);

			// La norme ne se signale pas : seuls les écarts portent une marque. Un
			// signal constant sur tout l'écran devient un ornement qu'on apprend à
			// ignorer, ici puis ailleurs.
			if($confidence !== NULL and ($norm === NULL or $confidence !== $norm)) {
				$h .= $this->getConfidenceMark($confidence);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le prix de la région, quand elle en publie un.
	 *
	 * Vide plutôt qu'un repli sur le prix national : une région sous le seuil de
	 * publication n'a pas de prix, et recopier celui du pays ferait croire à une
	 * mesure locale qui n'existe pas.
	 */
	private function getRegionCell(\structure\Structure $eStructure, Quotation $eQuotation, string $channel, array $filters, ?int $norm, bool $contributor): string {

		$result = $eQuotation['resultRegion'.$channel] ?? NULL;

		$h = '<div class="quotation-table-region text-end">';

			$h .= $this->getLabel(QuotationSetting::getAreaName($filters['region']));

			if($result === NULL) {

				$h .= \util\TextUi::none();

			} else {

				$h .= $this->getPriceLink($eStructure, $eQuotation, $filters, $filters['region'], $result['price'], $contributor);

				// La fiabilité se marque ici comme sur le prix national, et pour une raison
				// plus forte : une région réunit moins de fermes qu'un pays, c'est donc la
				// colonne où l'indice a le plus de chances de s'écarter de la norme.
				$confidence = QuotationSetting::getConfidenceLevel($result['confidence'] ?? NULL);

				if($confidence !== NULL and ($norm === NULL or $confidence !== $norm)) {
					$h .= $this->getConfidenceMark($confidence);
				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le nom de la région, en déroulant.
	 *
	 * La colonne s'ouvre sur la région de la ferme, mais la comparaison ne s'arrête
	 * pas à ses frontières : qui livre à cheval sur deux régions, ou se demande ce
	 * qui se pratique à côté, change de région sans quitter l'écran.
	 *
	 * Le déroulant est celui du framework : `data-dropdown` sur le déclencheur, la
	 * `.dropdown-list` en frère immédiat — `Lime.Dropdown.getListFromButton()` la
	 * cherche en `nextElementSibling`.
	 */
	private function getRegionChoice(\structure\Structure $eStructure, array $filters): string {

		$h = '<a class="quotation-table-region-choice" data-dropdown="bottom-end">'.QuotationSetting::getAreaShortName($filters['region']).'</a>';

		$h .= '<div class="dropdown-list">';

			$h .= '<div class="dropdown-title">'.s("Région").'</div>';

			foreach(QuotationSetting::getRegions() as $code => $name) {

				$url = ResultUi::url($eStructure, $filters, ['region' => $code]);

				$h .= '<a href="'.$url.'" class="dropdown-item'.(($filters['region'] === $code) ? ' selected' : '').'">'.$name.'</a>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le prix, en lien vers la fiche de la cotation sur la zone qui l'a produit.
	 *
	 * Chaque colonne mène à sa propre zone : cliquer sur le prix régional ouvre la
	 * fiche réglée sur la région, pas sur le pays. C'est la seule façon de ne pas
	 * perdre en chemin ce qu'on venait de regarder.
	 *
	 * Sans lien pour qui ne transmet pas ses prix : la fiche fait partie de ce que la
	 * réciprocité rend, et un lien qui mène à une page qui refuse est pire que pas de
	 * lien.
	 */
	private function getPriceLink(\structure\Structure $eStructure, Quotation $eQuotation, array $filters, ?string $area, float $price, bool $contributor): string {

		$money = \util\TextUi::money($price, precision: 2);

		if($contributor === FALSE or $area === NULL) {
			return '<b>'.$money.'</b>';
		}

		$url = ResultUi::url($eStructure, $filters, ['quotation' => $eQuotation['id'], 'area' => $area]);

		return '<a href="'.$url.'" class="quotation-table-link"><b>'.$money.'</b></a>';

	}

	private function getEvolutionCell(Quotation $eQuotation, string $channel, bool $stale): string {

		if($stale) {
			return '<div class="quotation-table-evolution text-end">'.$this->getLabel(s("Variation")).\util\TextUi::none().'</div>';
		}

		return '<div class="quotation-table-evolution text-end">'.$this->getLabel(s("Variation")).$this->getChip($eQuotation['evolution'.$channel]).'</div>';

	}

	/**
	 * La jauge : le repère central est la référence, le point est le lecteur.
	 *
	 * Sans contribution il ne reste que la piste vide. Ce qu'on réserve doit être
	 * absent et non atténué — une position grisée resterait lisible.
	 *
	 * L'échelle est bornée à POSITION_SCALE : au-delà le point bute sur le bord, et
	 * c'est assumé — passé un certain écart, c'est le chiffre qu'il faut lire, pas
	 * la barre.
	 *
	 * `$stack` sert le tableau d'une collecte, qui passe en rangs au téléphone
	 * (`util-table-stack-compact`) : la cellule s'y annonce par son `data-label`, et
	 * celle qui n'a rien à montrer, réserve ou tiret, n'y occupe pas de rangée. Au
	 * bureau, la colonne la garde pour rester alignée.
	 */
	public function getPositionCell(Quotation $eQuotation, bool $contributor, bool $stack = FALSE): string {

		$deviation = $eQuotation['deviation'] ?? NULL;

		// La réserve d'abord, et les deux branches séparées : elles disaient la même
		// chose alors qu'elles ne parlent pas de la même absence. Le tiret veut dire
		// « rien à comparer sur cette ligne » — mesuré au 22/08, 37 des 85 cotations
		// publiées sont dans ce cas pour une structure qui en déclare 48. Leur servir
		// la trame de déverrouillage ferait un reproche à qui contribue déjà.
		if($contributor === FALSE) {
			return $this->getReaderCell('quotation-table-position', s("Votre position"), new PanelUi()->getVeil(), $stack, TRUE);
		}

		if($deviation === NULL) {
			return $this->getReaderCell('quotation-table-position', s("Votre position"), \util\TextUi::none(), $stack, TRUE);
		}

		$place = max(0, min(100, 50 + $deviation / self::POSITION_SCALE * 50));

		$direction = ($deviation > 0) ? ' is-above' : ' is-below';

		$h = '<div class="quotation-position">';

			$h .= '<div class="quotation-position-track">';

				$h .= '<div class="quotation-position-gap'.$direction.'" style="left: '.round(min(50, $place), 1).'%; width: '.round(abs($place - 50), 1).'%"></div>';
				$h .= '<div class="quotation-position-reference" style="left: 50%"></div>';
				$h .= '<div class="quotation-position-own'.$direction.'" style="left: '.round($place, 1).'%"></div>';

			$h .= '</div>';

		$h .= '</div>';

		return $this->getReaderCell('quotation-table-position', s("Votre position"), $h, $stack, FALSE);

	}

	private function getStructuresCell(Quotation $eQuotation, array $result): string {

		$structures = $eQuotation['reference']['n'] ?? NULL;

		$value = ($structures === NULL) ? \util\TextUi::none() : $structures;

		return '<div class="quotation-table-structures text-end">'.$this->getLabel(s("Producteurs")).$value.'</div>';

	}

	private function getOwnCell(Quotation $eQuotation, string $channel): string {

		$own = $eQuotation['own'.$channel] ?? NULL;

		$value = ($own === NULL)
			? \util\TextUi::none()
			: '<span class="quotation-table-own-price">'.\util\TextUi::money($own, precision: 2).'</span>';

		return '<div class="quotation-table-own text-end">'.$this->getLabel(s("Moi")).$value.'</div>';

	}

	public function getDeviationCell(Quotation $eQuotation, bool $contributor, bool $stack = FALSE): string {

		$deviation = $eQuotation['deviation'] ?? NULL;

		if($contributor === FALSE) {
			return $this->getReaderCell('quotation-table-deviation', s("Votre écart"), new PanelUi()->getVeil(), $stack, TRUE);
		}

		if($deviation === NULL) {
			return $this->getReaderCell('quotation-table-deviation', s("Votre écart"), \util\TextUi::none(), $stack, TRUE);
		}

		return $this->getReaderCell('quotation-table-deviation', s("Votre écart"), $this->getChip($deviation * 100, s("= moyenne")), $stack, FALSE);

	}

	/**
	 * Une cellule de la position ou de l'écart du lecteur, voir `getPositionCell()` pour `$stack`.
	 * `$placeholder` dit que la valeur tient la place d'une donnée que le lecteur n'a pas : la trame
	 * d'une position réservée, ou le tiret faute de prix à comparer.
	 */
	private function getReaderCell(string $class, string $label, string $value, bool $stack, bool $placeholder): string {

		if($stack) {
			return '<div class="'.$class.' text-end'.($placeholder ? ' hide-sm-down' : '').'" data-label="'.encode($label).'">'.$value.'</div>';
		}

		return '<div class="'.$class.' text-end">'.$this->getLabel($label).$value.'</div>';

	}

	/**
	 * L'intitulé de colonne, répété dans la cellule et masqué tant que l'en-tête
	 * est là pour le dire.
	 *
	 * En dessous de 992px les cellules se replient sur deux pistes : elles ne sont
	 * plus sous rien, et « 151 » ne dit alors plus de quoi il est le compte.
	 */
	private function getLabel(string $label): string {
		return '<span class="quotation-table-label">'.$label.'</span>';
	}

	/**
	 * Pourquoi une cotation n'est pas publiée.
	 *
	 * L'effectif exact n'est jamais dit : sur un département à deux maraîchers,
	 * « une structure déclare » désigne quelqu'un.
	 */
	private function getReason(Quotation $eQuotation): string {

		if($eQuotation['offSeason']) {
			return s("Hors saison, reprise en {month}", ['month' => $this->getNextMonth($eQuotation)]);
		}

		return s("Pas assez de producteurs pour publier un prix");

	}

	/**
	 * Le mois de reprise est le prochain de la saison, pas le premier de l'année
	 * civile : en août, un poireau reprend en octobre et non en janvier.
	 */
	private function getNextMonth(Quotation $eQuotation): string {

		$months = (array)$eQuotation['seasonMonths'];

		if($months === []) {
			return '—';
		}

		sort($months);

		$current = (int)\Clock::format('n');
		$next = NULL;

		foreach($months as $month) {

			if($month > $current) {
				$next = $month;
				break;
			}

		}

		return \util\DateUi::getMonthName($next ?? $months[0]);

	}

	/**
	 * La pastille de variation. Le pourcentage arrive **déjà en pourcents** — c'est
	 * ce que rend addEvolution() — et non en proportion.
	 */
	public function getChip(?float $percent, ?string $neutral = NULL): string {

		// quotation-chip ne porte aucune forme : la ligne d'un tableau qui ne se cote plus grise sa pastille par lui
		// (quotation.css), une feuille de package ne prenant pas util-variation pour sujet.
		$attributes = ['class' => 'quotation-chip'];

		// Un prix sans mois d'avant vient d'apparaître, ce que l'acheteur lit : « nouveau », sur le châssis nu.
		if($percent === NULL) {
			return \main\DesignUi::getVariation(s("nouveau"), attributes: $attributes);
		}

		// L'écart nul prend « = » sur le châssis nu, comme partout, ou le libellé qui nomme la référence
		if(abs($percent) < 0.5) {
			return \main\DesignUi::getVariation($neutral ?? '=', attributes: $attributes);
		}

		// Une évolution de prix n'est ni bonne ni mauvaise en soi : la baisse qui sert
		// l'acheteur dessert le vendeur. La teinte reste neutre, la flèche dit le sens.
		$tone = ($neutral !== NULL)
			? (($percent > 0) ? 'above' : 'below')
			: 'neutral';
		$arrow = ($percent > 0) ? '▲' : '▼';

		// La flèche porte déjà le signe : « ▼ -1 % » le dit deux fois.
		return \main\DesignUi::getVariation($arrow.' '.round(abs($percent)).' %', $tone, $attributes);

	}

	public function getConfidenceMark(int $level): string {

		$h = '<span class="util-confidence is-'.$level.'">';

			for($bar = 1; $bar <= 3; $bar++) {
				$h .= '<span'.(($bar <= $level) ? ' class="is-on"' : '').'></span>';
			}

		$h .= '</span>';

		return $h;

	}

	/**
	 * La mention qui nomme la norme quand elle est basse.
	 *
	 * Sans elle, l'absence de marque se lirait comme « faible » alors qu'elle dit
	 * « comme les autres » — et une marque isolée au milieu d'une zone annoncée
	 * comme maigre passerait pour une incohérence.
	 */
	private function getConfidenceNotice(?int $norm): string {

		if($norm !== 1) {
			return '';
		}

		return '<div class="util-block-info">'.s("Sur ces critères, les panels sont réduits : les prix valent comme ordre de grandeur, pas comme référence. Les cotations mieux étayées portent une marque.").'</div>';

	}

}
?>
