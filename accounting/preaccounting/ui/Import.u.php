<?php
namespace preaccounting;

/**
 * La page d'un mois avant son import : la carte du mois en grand, une ligne par source que le bouton
 * prend, chacune dépliable sur ce qu'il en écrira, et le bouton en bas.
 */
class ImportUi {

	public function __construct() {
		\Asset::css('preaccounting', 'preaccounting.css');
	}

	public static function url(\structure\Structure $eStructure, string $month): string {

		return \structure\StructureUi::urlBase($eStructure).'/import/importer?from='.$month.'-01';

	}

	public function getHeader(\structure\Structure $eStructure, string $month): string {

		return \main\DesignUi::getPageHeader(
			s("Importer {value}", new PreaccountingUi()->getMonthName($month, ucfirst: FALSE)),
			back: \structure\StructureUi::urlBase($eStructure).'/import/ventes:synthese#'.new PreaccountingUi()->getMonthAnchor($month)
		);

	}

	/**
	 * La carte du mois en grand et son bouton, que doImportMonth repeint quand une source échoue après
	 * que d'autres sont entrées.
	 *
	 * @param array $sources ImportLib::getMonth()
	 */
	public function getContent(\structure\Structure $eStructure, string $month, array $sources, int $count): string {

		$h = '<div id="preaccounting-import-month">';

			$h .= '<div class="util-deck util-deck-open">';
				$h .= \main\DesignUi::getDeckHeadVisual('', p("{value} opération à importer", "{value} opérations à importer", $count));
				$h .= '<div class="util-deck-fold">';
					foreach($sources as $source) {
						$h .= $this->getSource($eStructure, $month, $source, count($sources) === 1);
					}
				$h .= '</div>';
			$h .= '</div>';

			$h .= '<div class="hide-sm-down mt-2">'.$this->getButton($month, $count, 'btn btn-xl btn-primary').'</div>';

			// Au téléphone, les listes dépliées éloignent le bouton : la barre le garde sous la main, comme sur l'écran de source
			$h .= '<div class="util-basket-bar hide-md-up">';
				$h .= '<div>';
					$h .= '<b>'.p("{value} opération", "{value} opérations", $count).'</b><br/>';
					$h .= new PreaccountingUi()->getMonthName($month, ucfirst: FALSE);
				$h .= '</div>';
				$h .= $this->getButton($month, $count, 'btn btn-primary');
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une source, en ligne de la carte qui se déplie sur place. Seule, elle est dépliée et n'a rien à replier.
	 */
	private function getSource(\structure\Structure $eStructure, string $month, array $source, bool $isSingle): string {

		$name = '<span class="util-deck-row-name">'.new PreaccountingUi()->getSourceName($source['source']).$this->getSourceDetail($source).$this->getSourceIgnored($source).'</span>';
		$todo = '<span class="preaccounting-import-source-todo">'.$source['count'].'</span>';

		$h = '<div class="util-deck-slot'.($isSingle ? ' util-deck-open' : '').'">';

			if($isSingle) {
				$h .= \main\DesignUi::getDeckHeadVisual('', NULL, more: $name, aside: $todo);
			} else {
				$h .= \main\DesignUi::getDeckHeadVisual('', NULL, more: $name, aside: $todo, toggle: \main\DesignUi::getDeckToggle('util-deck-slot'));
			}

			$h .= '<div class="util-deck-fold">';
				$h .= $this->getOperations($eStructure, $source);
				$h .= $this->getMore($eStructure, $month, $source);
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que la source importe sous son nom, à l'engagement, comme sur la carte du mois : ses documents
	 * puis ses règlements. En trésorerie, le compteur suffit.
	 */
	private function getSourceDetail(array $source): string {

		if($source['source']['documents'] === NULL) {
			return '';
		}

		$parts = [];

		if($source['cDocument']->notEmpty()) {
			$parts[] = match($source['source']['type']) {
				'invoice', ResumeLib::SOURCE_PURCHASE => p("{value} facture", "{value} factures", $source['cDocument']->count()),
				'sale' => p("{value} vente", "{value} ventes", $source['cDocument']->count()),
			};
		}

		if($source['cOperation']->notEmpty()) {
			$parts[] = p("{value} règlement", "{value} règlements", $source['cOperation']->count());
		}

		return '<span class="preaccounting-import-source-detail">'.implode(' · ', $parts).'</span>';

	}

	/** Ce que le bouton laissera dans la source, dont l'écran de la source dit le détail. */
	private function getSourceIgnored(array $source): string {

		if($source['ignored'] === 0) {
			return '';
		}

		return '<span class="preaccounting-import-source-detail color-warning">'.\Asset::icon('exclamation-triangle-fill').' '.p("{value} opération ne peut pas être importée", "{value} opérations ne peuvent pas être importées", $source['ignored']).'</span>';

	}

	/**
	 * Les opérations que le bouton importera, avec les écritures qu'elles donneront, dans la liste de l'écran
	 * de la source. À l'engagement, les documents du mois précèdent leurs règlements, comme sur cet écran,
	 * chacun sous son intertitre quand les deux sont là. Celles qu'il laissera suivent, avec leur motif.
	 */
	private function getOperations(\structure\Structure $eStructure, array $source): string {

		if($source['source']['type'] === 'bank') {
			return '<div class="util-deck-content"><div class="util-deck-bleed">'.new SaleUi()->getTable($eStructure, $source['cOperationShown'], $source['direction'], hasPaymentMethod: FALSE).'</div></div>';
		}

		if($source['cDocumentShown']->notEmpty() and $source['cOperationShown']->notEmpty()) {

			$groups = [
				match($source['source']['type']) {
					'invoice' => s("Les factures du mois"),
					ResumeLib::SOURCE_PURCHASE => s("Les factures reçues du mois"),
					'sale' => s("Les ventes du mois"),
				} => $source['cDocumentShown'],
				s("Les règlements rapprochés") => $source['cOperationShown'],
			];

		} else if($source['cDocumentShown']->notEmpty()) {
			$groups = ['' => $source['cDocumentShown']];
		} else {
			$groups = ['' => $source['cOperationShown']];
		}

		if($source['cIgnored']->notEmpty()) {
			$groups[s("Non importées")] = $source['cIgnored'];
		}

		$h = '<div class="util-deck-content">';
			$h .= '<div class="util-deck-bleed">';
				$h .= new SaleUi()->getTableGroups($eStructure, $groups, $source['direction'], hasPaymentMethod: TRUE);
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	// La liste s'arrête avant la fin : la suite se lit sur l'écran de la source
	private function getMore(\structure\Structure $eStructure, string $month, array $source): string {

		if($source['hasMore'] === FALSE) {
			return '';
		}

		$text = match($source['source']['type']) {
			'cash' => s("Les {value} opérations du cahier", $source['count']),
			'invoice' => s("Les {value} opérations des factures émises", $source['count']),
			ResumeLib::SOURCE_PURCHASE => s("Les {value} opérations des factures reçues", $source['count']),
			'sale' => s("Les {value} opérations des ventes sans facture", $source['count']),
			'wallet' => s("Les {value} opérations de la cagnotte", $source['count']),
			'bank' => s("Les {value} opérations bancaires", $source['count']),
		};

		$h = '<a href="'.PreaccountingUi::urlSource($eStructure, $month, $source['source']).'" class="util-deck-row">';
			$h .= '<span class="util-deck-row-name">'.$text.'</span>';
			$h .= '<span class="util-deck-arrow">'.\Asset::icon('chevron-right').'</span>';
		$h .= '</a>';

		return $h;

	}

	private function getButton(string $month, int $count, string $class): string {

		return '<a '.attrs([
			'class' => $class,
			'data-ajax' => \structure\StructureUi::urlConnected('/preaccounting/sale:doImportMonth'),
			'post-month' => $month,
			'data-waiter' => s("Import en cours..."),
			'data-confirm' => s("L'import est définitif ! Confirmez-vous cette action ?"),
		]).'>'.\Asset::icon('magic').' '.p("Importer l'opération", "Importer les {value} opérations", $count).'</a>';

	}

}
?>
