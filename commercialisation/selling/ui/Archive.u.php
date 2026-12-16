<?php
namespace selling;

class ArchiveUi {

	public function __construct() {

		\Asset::css('selling', 'sale.css');

	}

	public function getCsvPaymentHeader(): array {

		return [
			[
				'*** '.s("PAIEMENTS").' ***'
			],
			[
				s("Référence"),
				s("Mode de règlement"),
				s("Montant payé"),
				s("Date de paiement"),
			]
		];

	}

	public function getCsvItemHeader(): array {

		return [
			[
				'*** '.s("ARTICLES").' ***'
			],
			[
				s("Référence"),
				s("Libellé"),
				s("Quantité"),
				s("Prix unitaire TTC"),
				s("Montant TTC"),
				s("Montant HT"),
				s("Taux de TVA"),
			]
		];

	}

	public function getCsvTransactionHeader(): array {

		return [
			[
				'*** '.s("TRANSACTIONS").' ***'
			],
			[
				s("Référence"),
				s("Facture"),
				s("Date"),
				s("Montant TTC"),
				s("Montant HT"),
				s("Remise commerciale en %"),
				s("État de la transaction"),
				s("État du paiement"),
				s("Type d'opération"),
				s("Référence d'origine"),
				s("Marché d'origine"),
				s("Numéro de caisse"),
				s("Numéro de suite"),
				s("Heure de l'appareil"),
				s("Heure de réception"),
				s("Porteur du service"),
			]
		];

	}

	public function getCsvSetAsideHeader(): array {

		return [
			[
				'*** '.s("VENTES MISES DE CÔTÉ").' ***'
			],
			[
				s("Numéro de caisse"),
				s("Numéro de suite"),
				s("Motif"),
				s("État"),
				s("Référence de la vente reprise"),
				s("Numéro de suite d'origine"),
				s("Heure de l'appareil"),
				s("Heure de réception"),
				s("Montant TTC"),
				s("Règlements"),
				s("Lignes"),
			]
		];

	}

	/**
	 * Une vente mise de côté, sur une ligne. Une ligne d'avant le détail des envois ne garde que son en-tête : montant,
	 * règlements et lignes restent vides, un zéro y dirait une vente à zéro. Un article reconnu se relit sur l'article du
	 * marché de la vente, seul à donner son libellé et son taux : l'envoi n'en porte que le numéro.
	 */
	public function getCsvSetAside(MarketDeviceSetAside $eMarketDeviceSetAside, ?float $amount, \Collection $cItem, \Collection $cMethod): array {

		$content = $eMarketDeviceSetAside['content'];

		$row = [
			$eMarketDeviceSetAside['marketDevice']->empty() ? NULL : $eMarketDeviceSetAside['marketDevice']['id'],
			$eMarketDeviceSetAside['sequence'],
			MarketDeviceSetAsideUi::p('reason')->values[$eMarketDeviceSetAside['reason']],
			MarketDeviceSetAsideUi::p('status')->values[$eMarketDeviceSetAside['status']],
			$eMarketDeviceSetAside['sale']->empty() ? NULL : self::getSaleReference($eMarketDeviceSetAside['sale']),
			$content['corrects']['sequence'] ?? NULL,
			$content['soldAt'],
			$eMarketDeviceSetAside['createdAt'],
		];

		if($amount === NULL) {
			return array_merge($row, [NULL, NULL, NULL]);
		}

		$payments = [];

		foreach($content['payments'] as $payment) {

			$payments[] = s("{method} {amount}", [
				'method' => $cMethod->offsetExists($payment['method']) ? $cMethod[$payment['method']]['name'] : $payment['method'],
				'amount' => \util\TextUi::csvNumber($payment['amount'] / 100),
			]);

		}

		$lines = [];

		foreach($content['items'] as $item) {

			$isKnown = (
				$eMarketDeviceSetAside['reason'] !== MarketDeviceSetAside::ITEM_UNKNOWN and
				$cItem->offsetExists($item['parent']) and
				$cItem[$item['parent']]['sale']->is($eMarketDeviceSetAside['market'])
			);

			$lines[] = s("Article {parent}, {name}, quantité {number}, montant {price}, TVA {vatRate}", [
				'parent' => $item['parent'],
				'name' => $isKnown ? $cItem[$item['parent']]['name'] : '',
				'number' => \util\TextUi::csvNumber($item['number'] / 10000 * ($item['packaging'] ?? 10000) / 10000),
				'price' => \util\TextUi::csvNumber($item['price'] / 100),
				'vatRate' => $isKnown ? \util\TextUi::csvNumber($cItem[$item['parent']]['vatRate']) : '',
			]);

		}

		return array_merge($row, [
			\util\TextUi::csvNumber($amount),
			implode(' / ', $payments),
			implode(' / ', $lines),
		]);

	}

	public static function getOperationSale(): string {
		return s("Vente");
	}

	public static function getOperationCreditNote(): string {
		return s("Avoir");
	}

	public static function getReference(\payment\Payment $ePayment): ?string {

		if($ePayment['sale']->notEmpty()) {
			return self::getSaleReference($ePayment['sale']);
		}

		if($ePayment['invoice']->notEmpty()) {
			return self::getInvoiceReference($ePayment['invoice']);
		}

	}

	public static function getSaleReference(Sale $eSale): ?string {
		return s("Vente n°{value}", $eSale['document']);
	}

	public static function getInvoiceReference(Invoice $eInvoice): ?string {
		return s("Facture n°{value}", $eInvoice['number']);
	}

	/**
	 * Au-dessus d'une liste d'archives, sur hier (`MainSetting::$archiveOpen`) : elles se lisent, et se génèrent et se
	 * téléchargent sur la production, à l'adresse de la même liste.
	 */
	public static function getClosed(string $path): string {

		$h = '<div class="util-block-info">';
			$h .= '<p>'.s("Téléchargez et générez vos archives sur Ouvretaferme.").'</p>';
			$h .= '<a href="'.\main\MainSetting::$productionOrigin.$path.'" class="btn btn-primary">'.s("Ouvrir les archives").'</a>';
		$h .= '</div>';

		return $h;

	}

	public function getList(\structure\Structure $eStructure, \Collection $cArchive): string {

		if(new Archive()->acceptRead() === FALSE) {
			$h = self::getClosed(\structure\StructureUi::urlSellingSalesArchives($eStructure));
		} else {
			$h = '<div class="util-block-info">';
			$h .= '<p>'.s("Les archives de vos données de vente contiennent l'intégralité de vos ventes destinées aux clients particuliers pour lesquelles un paiement a été enregistré ou qui ont été marquées comme livrées. Elles peuvent être communiquées à l'administration fiscale en cas de contrôle ou être utilisées pour vos analyses personnelles.").'</p>';
			$h .= '</div>';
		}

		if($cArchive->empty()) {
			$h .= \main\DesignUi::getBlockEmpty(s("Aucune archive de vos ventes"));
			return $h;
		}

		$h .= '<div class="util-overflow-md">';

			$h .= '<table class="tr-even">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th class="td-min-content text-center">'.s("Archive").'</th>';
						$h .= '<th>'.s("Début").'</th>';
						$h .= '<th>'.s("Fin").'</th>';
						$h .= '<th>'.s("SHA256").'</th>';
						$h .= '<th>'.s("Généré").'</th>';
						if(new Archive()->acceptRead()) {
							$h .= '<th></th>';
						}
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

				foreach($cArchive as $eArchive) {

					$h .= '<tr>';
						$h .= '<td class="text-center">';
							$h .= '<span class="badge badge-reference">'.$eArchive['id'].'</span>';
						$h .= '</td>';
						$h .= '<td>';
							$h .= \util\DateUi::numeric($eArchive['from']);
						$h .= '</td>';
						$h .= '<td>';
							$h .= \util\DateUi::numeric($eArchive['to']);
						$h .= '</td>';
						$h .= '<td>';
							$h .= '<span class="sale-archive-sha256 util-annotation">'.$eArchive['sha256'].'</span>';
						$h .= '</td>';
						$h .= '<td>';
							$h .= \util\DateUi::numeric($eArchive['createdAt'], \util\DateUi::DATE_HOUR_MINUTE);
						$h .= '</td>';
						if($eArchive->acceptRead()) {
							$h .= '<td>';
								$h .= '<a href="/selling/archives:get?id='.$eArchive['id'].'" data-ajax-download data-waiter class="btn btn-outline-primary">'.\Asset::icon('file-earmark-zip').' '.s("Télécharger").'</a>';
							$h .= '</td>';
						}
					$h .= '</tr>';
				}
				$h .= '</tbody>';
			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	public function getArchiveName(Archive $eArchive): string {
		return s("archive-ventes-{value}.zip", $eArchive['id']);
	}

	/**
	 * Le mode d'emploi joint au fichier, pour l'administration fiscale qui le reçoit sans connaître Ouvretaferme.
	 */
	public function getNotice(Archive $eArchive, string $integrity): string {

		$file = 'archive-'.$eArchive['id'].'.csv';

		$text = s("Archive {id} des ventes, du {from} au {to}, générée le {createdAt}", [
			'id' => $eArchive['id'],
			'from' => \util\DateUi::numeric($eArchive['from']),
			'to' => \util\DateUi::numeric($eArchive['to']),
			'createdAt' => \util\DateUi::numeric($eArchive['createdAt'], \util\DateUi::DATE_HOUR_MINUTE),
		])."\n\n";

		$text .= s("CONTENU")."\n\n";
		$text .= s("Le fichier {value} contient les ventes aux clients particuliers sécurisées pendant la période, les paiements reçus pour ces ventes, leurs articles et les ventes mises de côté de la période.", $file)." ".s("La date d'une transaction est celle de sa création. Une vente créée à la fin d'une période et sécurisée au début de la suivante figure donc dans l'archive de la suivante.")."\n\n";
		$text .= s("Il est au format CSV, encodé en UTF-8, avec le point-virgule comme séparateur de champs et la virgule comme séparateur décimal. Les dates sont écrites année-mois-jour, suivies de l'heure pour la date d'une transaction.")."\n\n";
		$text .= s("Il enchaîne quatre tableaux. Chacun s'ouvre sur une ligne de titre, puis sur une ligne qui nomme ses colonnes, dans l'ordre ci-dessous. Les trois premiers se relient par la référence de la vente, ou par celle de sa facture pour un paiement qui ne désigne pas de vente. Les transactions donnent cette référence dans la colonne Facture. Le quatrième n'entre dans aucun total, sauf une reprise, désignée par la référence de sa vente.")."\n";

		foreach([$this->getCsvTransactionHeader(), $this->getCsvPaymentHeader(), $this->getCsvItemHeader(), $this->getCsvSetAsideHeader()] as [$title, $columns]) {

			$text .= "\n".$title[0]."\n";

			foreach($columns as $column) {
				$text .= '- '.$column."\n";
			}

		}

		$text .= "\n".new \securing\SignatureUi()->getNoticeIntegrity($file, $eArchive['sha256'], $integrity);

		return $text;

	}

	public function create(\selling\Archive $eArchive): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/selling/archives:doCreate', ['class' => 'archive-form-unknown']);

			$h .= $form->asteriskInfo();

			$h .= $form->hidden('structure', $eArchive['structure']);
			$h .= $form->dynamicGroups($eArchive, ['from*', 'to*']);

			$h .= $form->group(
				content: $form->submit(
					s("Créer l'archive"),
					['data-waiter' => s("Création en cours")]
				)
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-archive-create',
			title: s("Créer une archive des ventes"),
			body: $h
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = \selling\Archive::model()->describer($property, [
			'from' => s("Début des données à archiver"),
			'to' => s("Fin des données à archiver"),
		]);

		return $d;

	}

}
?>
