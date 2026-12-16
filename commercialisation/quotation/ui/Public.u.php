<?php
namespace quotation;

/**
 * Les relevés de prix ouverts à tous.
 *
 * Un seul chiffre par cotation, le prix moyen national, et la promesse de ce
 * qu'on obtient en participant. La page n'a pas de filtres : les proposer sans
 * pouvoir les servir donnerait l'illusion d'un écran complet dont tout serait
 * grisé.
 */
class PublicUi {

	const SAMPLE_QUOTATIONS = [
		'carotte' => 'kg',
		'laitue' => 'one',
	];

	private static function isSample(Quotation $eQuotation): bool {

		$plant = $eQuotation['plant']['fqn'] ?? NULL;

		return (
			$plant !== NULL and
			(self::SAMPLE_QUOTATIONS[$plant] ?? NULL) === ($eQuotation['unit']['fqn'] ?? NULL)
		);

	}

	/**
	 * Où renseigner ses prix. Le tunnel fabrique une ferme et un compte : il sert qui n'a pas de compte, un compte
	 * renseigne ses prix depuis une ferme qu'il gère, et un compte sans une telle ferme n'a nulle part où aller.
	 */
	private ?string $urlContribute;

	public function __construct(
		private bool $isLogged = FALSE,
		\structure\Structure $eStructureContribute = new \structure\Structure()
	) {

		if($eStructureContribute->notEmpty()) {
			$this->urlContribute = QuotationUi::url($eStructureContribute);
		} else if($isLogged) {
			$this->urlContribute = NULL;
		} else {
			$this->urlContribute = ContributeUi::url();
		}

		\Asset::css('quotation', 'quotation.css');

		// `getCta()` pose lui-même `feature-blocks`, une classe de cette feuille : la
		// page la demande pour son propre markup, sans compter sur l'instance de
		// \main\PublicUi qui la charge aussi.
		\Asset::css('main', 'public.css');

	}

	/**
	 * Les prix lisibles sans compte, juste sous le titre : ce qu'on vient chercher passe avant ce qu'il faut donner.
	 *
	 * Seuls le prix et le nombre de répondants sortent de `resultPrivate` : le reste du résultat est la contrepartie
	 * des contributeurs.
	 */
	public function getSample(int $respondents, string $date, \Collection $cQuotation): string {

		$cQuotationSample = $cQuotation->find(fn(Quotation $eQuotation) => (
			self::isSample($eQuotation) and
			$eQuotation['resultPrivate'] !== NULL
		));

		if($cQuotationSample->empty()) {
			return '';
		}

		// Sans contribution possible, rien à comparer : le nombre de producteurs et la date restent à la ligne du relevé.
		if($this->urlContribute === NULL) {
			$lead = s("Prix moyens nationaux en vente directe.");
		} else {
			$lead = s("Comparez vos prix à ceux de {respondents} producteurs. Prix moyens nationaux en vente directe, au relevé du {date}.", ['respondents' => \util\TextUi::number($respondents), 'date' => \util\DateUi::textual($date, \util\DateUi::DAY_MONTH)]);
		}

		$content = \main\DesignUi::getBandHead(
			s("Les prix <balise>de ce relevé</balise>", ['balise' => '<span class="color-encre-accent">']),
			$lead
		);

		$content .= '<div class="util-figures-band quotation-public-sample">';

			foreach($cQuotationSample as $eQuotation) {

				$content .= '<div>';
					$content .= '<div class="util-figure-value">'.\util\TextUi::money($eQuotation['resultPrivate']['price'], precision: 2).'</div>';
					$content .= '<div class="util-figure-label">'.encode($eQuotation['name']).', '.s("par {unit}", ['unit' => encode($eQuotation['unit']['singular'])]).'<br/>'.p("{value} producteur", "{value} producteurs", $eQuotation['resultPrivate']['n']).'</div>';
				$content .= '</div>';

			}

		$content .= '</div>';

		return \main\DesignUi::getBand($content);

	}

	/**
	 * Le relevé lui-même : les deux chiffres, la recherche et les tableaux.
	 *
	 * Rassemblés dans le `.container` du gabarit, que la page ne pose plus autour
	 * d'elle depuis qu'elle est en pleine largeur comme les pages de fonctionnalité.
	 */
	public function getPrices(int $respondents, string $date, \Collection $cQuotation, \Collection $cSector): string {

		// Pas de `feature-blocks` ici : cette classe donne sa couleur à la bande brossée
		// des pages de présentation, qui doit rester sur le seul bloc d'appel. Le relevé est du
		// contenu, pas un argument.
		$h = '<section class="quotation-public-prices">';
			$h .= '<div class="container">';
				$h .= $this->getReport($respondents, $date, $cQuotation, $cSector);
			$h .= '</div>';
		$h .= '</section>';

		return $h;

	}

	/**
	 * Les deux chiffres et les tableaux, sans section ni conteneur : la page Relevés de prix des outils de la
	 * communauté les pose dans son propre écran, qui a déjà son conteneur et ses marges.
	 */
	public function getReport(int $respondents, string $date, \Collection $cQuotation, \Collection $cSector): string {
		return $this->getSummary($respondents, $date).$this->getTable($cQuotation, $cSector);
	}

	private function getSummary(int $respondents, string $date): string {

		return \main\DesignUi::getFiguresLine([
			\main\DesignUi::getFiguresLineItem(\util\TextUi::number($respondents), s("Répondants")),
			\main\DesignUi::getFiguresLineItem(\util\DateUi::numeric($date), s("Relevé"))
		], 'mb-2');

	}

	/**
	 * Les prix, par filière puis par espèce.
	 *
	 * Le même découpage que l'écran des contributeurs, pour que celui qui s'inscrit
	 * retrouve la page qu'il vient de lire.
	 */
	private function getTable(\Collection $cQuotation, \Collection $cSectorAll): string {

		if($cQuotation->empty()) {
			return '<div class="util-empty">'.s("Il n'y a pas encore assez de prix pour publier un relevé.").'</div>';
		}

		$h = '';

		foreach($cSectorAll as $eSector) {

			$cSector = $cQuotation->find(fn(Quotation $eQuotation) => $eQuotation['sector']->is($eSector));

			if($cSector->empty()) {
				continue;
			}

			$h .= $this->getSector($cSector, $eSector['name']);

		}

		return $h;

	}

	private function getSector(\Collection $cQuotation, string $label): string {

		$published = 0;

		foreach($cQuotation as $eQuotation) {
			$published += (int)($eQuotation['resultPrivate'] !== NULL);
		}

		if($published === 0) {
			return '';
		}

		$h = '<div class="quotation-sector">';

			$h .= '<h2>'.encode($label).' '.\main\DesignUi::getCounter($published).'</h2>';

			$h .= '<div class="util-table util-table-even util-table-sticky util-table-stack util-table-stack-compact util-list-cards util-table-plain quotation-table quotation-public-table">';

				$h .= '<div class="util-table-head hide-xs-down">';
					$h .= '<div>'.s("Produit").'</div>';
					$h .= '<div class="quotation-table-price text-end">'.s("Vente directe").' <small>'.s("TTC").'</small></div>';
					// La colonne réservée porte un prix et non plus « votre position » : ce
					// qui manque au visiteur se nomme alors, au lieu de désigner une notion
					// qu'il ne connaît pas encore.
					$h .= '<div class="quotation-public-locked text-center">'.s("Magasin").' <small>'.s("HT").'</small></div>';
					$h .= '<div class="quotation-public-locked text-center">'.s("Votre position").'</div>';
					$h .= '<div class="quotation-table-structures text-end">'.s("Répondants").'</div>';
				$h .= '</div>';

				foreach($cQuotation as $eQuotation) {

					if($eQuotation['resultPrivate'] !== NULL) {
						$h .= $this->getRow($eQuotation);
					}

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Au téléphone, le rang qui mène à la contribution s'ouvre entier et finit sur son chevron, à droite
	 * du prix ou de la condition « Avec vos prix ».
	 */
	private function getRow(Quotation $eQuotation): string {

		$result = $eQuotation['resultPrivate'];

		$h = '<div class="util-table-row quotation-table-row'.($this->urlContribute === NULL ? '' : ' util-table-row-open').'">';

			$name = '<span>'.encode($eQuotation['name']).'</span> ';
			$name .= '<span class="quotation-table-unit">'.s("par {unit}", ['unit' => encode($eQuotation['unit']['singular'])]).'</span>';

			// Le nom de la cotation mène à la contribution, et à rien pour qui n'a nulle part où contribuer.
			$h .= '<div class="quotation-table-plant">';
				$h .= TableUi::getVignette($eQuotation, ($this->urlContribute === NULL) ?
					'<span class="quotation-table-name">'.$name.'</span>' :
					'<a href="'.$this->urlContribute.'" class="quotation-table-name quotation-table-name-link">'.$name.'</a>'
				);
			$h .= '</div>';

			// « Avec vos prix » est une condition : à qui ne peut pas la remplir, la cellule ne dit rien.
			$h .= '<div class="quotation-table-price util-table-stack-action text-end">';

				if(self::isSample($eQuotation)) {
					// La tête qui dit TTC au bureau part au téléphone : l'attribut évite d'écrire la mention deux fois.
					$h .= '<b class="quotation-public-taxes" data-taxes="'.s("TTC").'">'.\util\TextUi::money($result['price'], precision: 2).'</b>';
				} else if($this->urlContribute !== NULL) {
					$h .= '<span class="color-muted">'.s("Avec vos prix").'</span>';
				}

				// Le chevron du rang, sans jumeau : au bureau, le nom mène à la même contribution, et le CSS ne tire
				// pas d'un lien de cellule celui qui couvre le rang (`util-table-row-open`).
				if($this->urlContribute !== NULL) {
					$h .= ' <a href="'.$this->urlContribute.'" class="hide-md-up">'.\Asset::icon('chevron-right').'</a>';
				}

			$h .= '</div>';

			// Les colonnes réservées gardent une cellule par ligne : c'est ce qui leur laisse
			// l'alternance du tableau, qu'une cellule fusionnée sur toute la hauteur aurait
			// effacée.
			$h .= '<div class="quotation-public-locked"></div>';
			$h .= '<div class="quotation-public-locked"></div>';

			$h .= '<div class="quotation-table-structures text-end" data-label="'.s("Répondants").'">'.$result['n'].'</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que l'inscription ajoute, au gabarit des pages de fonctionnalité.
	 *
	 * Les contreparties sont nommées une par une plutôt que suggérées : c'est
	 * l'envers exact de ce que la page publique retient, et le lister est plus
	 * convaincant qu'une invitation générale.
	 */
	public function getCta(): string {

		if($this->urlContribute === NULL) {
			return '';
		}

		return \main\DesignUi::getBrushedBand($this->getCtaBlock(), 'feature-blocks quotation-cta', bottom: FALSE);

	}

	private function getCtaBlock(): string {

		$after = '<div class="feature-block-buttons"><a href="'.$this->urlContribute.'" class="btn btn-terracota">'.s("Renseigner mes prix").'</a></div>';

		// Le tunnel ne crée un compte qu'à qui n'en a pas (`contribute.p.php`).
		$texts = [];

		if($this->isLogged === FALSE) {
			$texts[] = s("Quatre étapes, dont la dernière crée votre compte.");
		}

		$urlData = \main\SiteUi::getSitePage('data');

		if($urlData !== NULL) {
			$texts[] = '<a href="'.$urlData.'">'.s("En savoir plus sur le traitement des données").'</a>';
		}

		if($texts !== []) {
			$after .= '<p class="mt-1">'.implode(' ', $texts).'</p>';
		}

		return new \main\PublicUi()->getBlock(
			s("Fruits, <balise>légumes</balise> et aromatiques", ['balise' => '<span class="color-encre-accent">']),
			s("Renseignez vos prix et vous verrez ceux des autres producteurs et productrices sur {siteName}, pour tous les légumes, fruits et aromatiques."),
			// Trois captures plutôt qu'une : les arguments listés dessous parlent de la
			// région, de la fourchette et de l'évolution, et une capture unique n'en
			// montrait qu'un. Le carrousel s'active de lui-même à partir de deux, et
			// affiche la première du tableau à l'ouverture.
			['quotation-evolution.jpg', 'quotation-regions.jpg', 'quotation-detail.jpg'],
			[
				s("Le prix de votre région ou de votre département, et pas seulement le prix national"),
				s("La fourchette des prix pratiqués, et votre position dans cette fourchette"),
				s("Le prix en vente aux professionnels, en bio ou en conventionnel"),
				s("L'évolution semaine par semaine, et d'une année sur l'autre"),
			],
			0,
			// Sans les boutons « Inscription » et « Essayer la démo » du gabarit : ici
			// l'appel n'est pas de créer un compte mais de renseigner ses prix.
			buttons: FALSE,
			after: $after
		);

	}

}
?>
