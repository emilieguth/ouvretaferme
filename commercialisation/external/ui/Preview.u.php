<?php
namespace external;

/**
 * La page des ventes à importer d'une structure sans l'offre (planche 7bis, piste B, décidée le 2026-11-16) : l'affiche
 * posée sur la forme du tableau, le ticket figuré d'une vente de la structure à la place de l'ami, les documents qui
 * s'importent, puis l'offre Gestion. Tout ce qui se compte vient de PreviewLib::get().
 */
class PreviewUi {

	public function __construct() {
		\Asset::css('external', 'document.css');
	}

	public function getLocked(\structure\Structure $eStructure, array $preview, array $page): string {

		[$lines, $remaining, $total] = $this->getReceiptLines($preview);

		$poster = \main\DesignUi::getStartPoster(
			title: s("La fonctionnalité d'import de vente est accessible aux abonnés."),
			// L'élision tient au mot en couleur, que l'affiche rend insécable : seule, elle finirait la ligne du dessus
			word: s("d'import de vente"),
			art: $this->getReceipt($preview, $lines, $remaining, $total),
			pills: [
				['receipt-cutoff', s("Ticket de balance"), '', 'commercialisation'],
				['receipt', s("Facture"), '', 'commercialisation'],
				['cart', s("Commande"), '', 'commercialisation'],
				['printer', s("Ticket de caisse"), '', 'commercialisation'],
			],
			offer: first(\structure\StructureUi::getObserverEntries('getClosedOfferEntries', $eStructure, $page)),
			offerLast: TRUE,
			offerFriendBesideName: TRUE
		);

		return '<div class="external-locked">'.\main\DesignUi::getLockedPoster($this->getLockedShapes(), $poster).'</div>';

	}

	// Des rangées de barres comme les lignes du tableau : la date de dépôt, le document, le client, le montant, ce qui reste à faire, l'état.
	protected function getLockedShapes(): string {

		$h = '';

		foreach(array_merge(...array_fill(0, 4, [[7, 12, 8, 4, 14, 6], [7, 9, 4, 11, 6], [7, 14, 10, 5, 9, 6], [7, 10, 13, 6]])) as $widths) {
			$h .= \main\DesignUi::getLockedLegend($widths);
		}

		return $h;

	}

	// Les lignes du ticket figuré : celles de la vente choisie, ou celles de l'exemple quand la structure n'en a aucune à montrer.
	protected function getReceiptLines(array $preview): array {

		if($preview['type'] === PreviewLib::EXAMPLE) {
			return [$this->getExampleLines(), 23, 424.62];
		}

		$eSale = $preview['eSale'];

		$lines = [];

		foreach($eSale['cItem'] as $eItem) {
			$lines[] = [
				'receipt' => $eItem['name'],
				'number' => $eItem['number'],
				'unit' => $eItem['unit'],
				'price' => $eItem['price'],
			];
		}

		return [$lines, $eSale['itemsRemaining'], $eSale['receiptTotal']];

	}

	// Le ticket figuré tel qu'une balance l'imprime : la vente n'a pas de photo, elle a été saisie à la main.
	protected function getReceipt(array $preview, array $lines, int $remaining, ?float $total): string {

		$h = '<div class="util-offer-receipt">';

			$h .= '<div><b>'.match($preview['type']) {
				PreviewLib::MARKET, PreviewLib::EXAMPLE => s("Rapport Z"),
				PreviewLib::SALE => s("Bon de livraison"),
			}.'</b></div>';

			if($preview['type'] !== PreviewLib::EXAMPLE) {
				$h .= '<div><span>'.\util\DateUi::numeric($preview['eSale']['deliveredAt'], \util\DateUi::DATE).'</span></div>';
			}

			$h .= '<hr/>';

			foreach($lines as $line) {
				$h .= '<div><span><span class="util-offer-receipt-name">'.encode($line['receipt']).'</span> '.$this->getQuantity($line).'</span><span>'.($line['price'] === NULL ? '' : \util\TextUi::number($line['price'])).'</span></div>';
			}

			if($remaining > 0) {
				$h .= '<div><span>'.p("… {value} autre ligne", "… {value} autres lignes", $remaining).'</span></div>';
			}

			$h .= '<hr/>';

			$h .= '<div><b>'.s("Total").'</b><b>'.($total === NULL ? '' : \util\TextUi::number($total)).'</b></div>';

		$h .= '</div>';

		return $h;

	}

	protected function getQuantity(array $line): string {

		if($line['number'] === NULL) {
			return '';
		}

		return \product\UnitUi::getValue($line['number'], $line['unit'], short: TRUE);

	}

	// Le marché d'une structure du parc, sans son nom ni celui du marché (offre-verrou, tour 6, F2), sous les noms courts que la balance imprime.
	protected function getExampleLines(): array {

		return [
			['receipt' => s("Tomate ronde"), 'number' => 12.34, 'unit' => 'kg', 'price' => 55.53],
			['receipt' => s("Tomate anc."), 'number' => 6.9, 'unit' => 'kg', 'price' => 42.08],
			['receipt' => s("Patate douce"), 'number' => 6.05, 'unit' => 'kg', 'price' => 33.3],
			['receipt' => s("Tom. cerise"), 'number' => 2.74, 'unit' => 'kg', 'price' => 32.88],
			['receipt' => s("Poivron"), 'number' => 5.52, 'unit' => 'kg', 'price' => 29.83],
		];

	}

}
?>
