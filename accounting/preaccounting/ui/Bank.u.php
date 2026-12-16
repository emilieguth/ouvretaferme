<?php
namespace preaccounting;

/**
 * L'écran des opérations bancaires d'un mois, dans la liste des autres sources : celles que l'historique
 * attribue, cochées et décochables. Celles qu'il ne peut pas proposer se comptent au-dessus.
 */
class BankUi {

	// Une opération bancaire n'a ni document ni règlement à attendre : la liste se montre seule
	const SECTIONS = ['documents' => FALSE, 'operations' => FALSE, 'waiting' => NULL, 'sentence' => FALSE, 'nFixable' => 0, 'nAwaiting' => 0];

	public function __construct() {
		\Asset::css('preaccounting', 'preaccounting.css');
		\Asset::css('preaccounting', 'invoicing.css');
	}

	public static function url(\structure\Structure $eStructure, string $month): string {

		return \structure\StructureUi::urlBase($eStructure).'/import/banque?from='.$month.'-01';

	}

	// Une opération non proposée s'attribue là où elle se retrouve, parmi les opérations bancaires. Le lien mène à
	// celles du mois que l'import n'a pas proposées, tous comptes confondus, et retirer leur jeton rend les opérations
	// du mois sans écriture
	public static function urlUnproposed(\structure\Structure $eStructure, string $month, array $ids): string {

		return new \bank\CashflowOmniboxUi()->getUrl($eStructure, [], [
			'status' => \bank\Cashflow::WAITING,
			'periodStart' => $month.'-01',
			'periodEnd' => date('Y-m-t', strtotime($month.'-01')),
			'ids' => implode(',', $ids),
		], []);

	}

	public function setMeta(\StructureTemplate $t, \structure\Structure $eStructure, string $from, string $create): void {

		$t->title = PreaccountingUi::getImportPageTitle($eStructure);
		$t->canonical = self::url($eStructure, mb_substr($from, 0, 7));

		$t->nav = 'accounting';
		$t->subNav = 'import';

		$t->mainTitle = \main\DesignUi::getPageHeader(
			PreaccountingUi::getImportTitle($eStructure),
			back: \structure\StructureUi::urlBase($eStructure).'/import/ventes:synthese#'.new PreaccountingUi()->getMonthAnchor(mb_substr($from, 0, 7)),
			create: $create
		);

	}

	public function getMonthTitle(string $from): string {

		$h = '<h2 class="mt-2 mb-2">';
			$h .= '<span class="badge badge-accounting">'.s("Opérations bancaires").'</span>';
			$h .= ' | '.new PreaccountingUi()->getMonthName(mb_substr($from, 0, 7));
		$h .= '</h2>';

		return $h;

	}

	/**
	 * La liste des opérations que l'import propose, cochées et décochables. Celles qu'il ne peut pas proposer n'y
	 * figurent pas : la page les compte au-dessus, et y renvoie parmi les opérations bancaires.
	 *
	 * @param int[] $unproposedIds
	 */
	public function getContent(\structure\Structure $eStructure, \Collection $cCashflow, string $from, int $nReady, array $unproposedIds): string {

		$h = $this->getUnproposed($eStructure, $from, $unproposedIds);

		// Un mois dont aucune opération n'est proposée n'est pas un mois sans opération, le bloc au-dessus les compte
		if($cCashflow->empty()) {
			$h .= '<div class="util-empty">'.($unproposedIds !== [] ? s("Aucune opération bancaire proposée ce mois-ci.") : s("Aucune opération bancaire à importer ce mois-ci.")).'</div>';
			return $h;
		}

		$h .= '<h3>'.\Asset::icon('1-circle-fill').' '.s("Les opérations bancaires du mois").'</h3>';
		$h .= new SaleUi()->list($eStructure, $cCashflow, $from, 'bank', $nReady, self::SECTIONS, '/preaccounting/bank:doImport', \invoicing\Invoicing::IN);

		return $h;

	}

	private function getUnproposed(\structure\Structure $eStructure, string $from, array $unproposedIds): string {

		if($unproposedIds === []) {
			return '';
		}

		$h = '<div class="util-block-todo">';
			$h .= '<div class="util-block-info-text">';
				$h .= '<div class="util-block-info-title">'.p("Une opération bancaire n'a pas pu être proposée", "{value} opérations bancaires n'ont pas pu être proposées", count($unproposedIds)).'</div>';
				$h .= '<div class="util-block-info-help">'.s("Ouvretaferme n'est pas en mesure de faire des propositions d'écritures fiables à 100 % pour ces opérations.").'</div>';
			$h .= '</div>';
			$h .= '<div class="util-block-info-actions">';
				$h .= '<a href="'.self::urlUnproposed($eStructure, mb_substr($from, 0, 7), $unproposedIds).'" class="btn">'.s("Voir ces opérations bancaires").'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le libellé ouvre le panneau d'attribution, prérempli quand l'historique désigne un compte, sur toutes les
	 * lignes : une opération prête s'attribue aussi à la main. Le montant est celui du relevé sans son signe, le
	 * sens de chaque ligne de l'écriture étant dans la colonne D/C. Le justificatif qui confirme l'opération se
	 * nomme sans son tiers, que la colonne Tiers porte déjà.
	 */
	public function getReferenceAmountDateCustomer(\bank\Cashflow $eCashflow): array {

		// En bloc, le libellé prend au téléphone une rangée entière, comme les mentions d'une référence : laissé
		// dans la piste de la référence, faite pour un numéro court, il élargirait toute la liste
		$reference = '<div><a href="'.\structure\StructureUi::urlConnected('/bank/cashflow:allocate').'&id='.$eCashflow['id'].'&origin=bank-history">'.encode($eCashflow->getMemo()).'</a></div>';

		if($eCashflow['proposal'] !== NULL and $eCashflow['proposal']['eOperationInvoice']->notEmpty()) {
			$reference .= '<div class="util-annotation">'.$this->getInvoice($eCashflow['proposal']['eOperationInvoice']).'</div>';
		} else if($eCashflow['proposal'] !== NULL) {
			$reference .= '<div class="util-annotation">'.p("Compte utilisé une fois pour ce libellé", "Compte utilisé {value} fois pour ce libellé", $eCashflow['proposal']['count']).'</div>';
		}

		if($eCashflow['proposal'] !== NULL and $eCashflow['proposal']['eProof']->notEmpty()) {
			$eProof = $eCashflow['proposal']['eProof'];
			$reference .= '<div class="util-annotation"><a href="'.\proof\ProofUi::url($eProof).'">'.encode(\proof\ProofUi::getNatureNumber($eProof)).'</a></div>';
		}

		$eThirdParty = ($eCashflow['proposal'] === NULL) ? $eCashflow['suggestedThirdParty'] : $eCashflow['proposal']['eThirdParty'];
		$customer = $eThirdParty->empty() ? '' : encode($eThirdParty['name']);

		$amount = '<div>'.\util\TextUi::money(abs($eCashflow['amount'])).'</div>';

		return [$reference, $amount, $eCashflow['date'], $customer];

	}

	/**
	 * La facture que l'opération règle, ou l'avoir qu'elle encaisse, par sa pièce et sa date, en lien vers son
	 * écriture au livre journal. Un à-nouveau est daté de l'ouverture : la date de sa pièce est celle de la facture,
	 * et le lien mène à la ligne d'origine de la facture, dans son exercice, plutôt qu'à toute l'écriture
	 * d'ouverture, qui porte les reports de tous les comptes.
	 */
	private function getInvoice(\journal\Operation $eOperation): string {

		$date = \util\DateUi::numeric($eOperation['documentDate'] ?? $eOperation['date'], \util\DateUi::DATE);
		$isCreditNote = ($eOperation['type'] === \journal\Operation::DEBIT);

		if($eOperation['document'] === NULL) {
			$invoice = $isCreditNote ? s("Avoir du {date}", ['date' => $date]) : s("Facture du {date}", ['date' => $date]);
		} else {
			$invoice = $isCreditNote ?
				s("Avoir {document} du {date}", ['document' => encode($eOperation['document']), 'date' => $date]) :
				s("Facture {document} du {date}", ['document' => encode($eOperation['document']), 'date' => $date]);
		}

		return '<a href="'.\structure\StructureUi::urlJournal(eFinancialYear: $eOperation['eFinancialYearInvoice']).'/livre-journal?hash='.encode($eOperation['invoiceHash']).'">'.$invoice.'</a>';

	}

	public static function getSwitchPlaceholder(): string {
		return '<span class="preaccounting-bank-switch"></span>';
	}

	public static function getSwitchId(\bank\Cashflow $eCashflow): string {
		return 'preaccounting-bank-switch-'.$eCashflow['id'];
	}

	/**
	 * Le geste de l'interrupteur ne repeint que lui : une ligne de tableau hors de son tableau ne se reconstruit
	 * pas côté client.
	 */
	public function getSwitch(\structure\Structure $eStructure, \bank\Cashflow $eCashflow, string $from): string {

		$h = '<span id="'.self::getSwitchId($eCashflow).'" class="preaccounting-bank-switch">';
			$h .= \util\TextUi::switch([
				'class' => 'field-switch-sm',
				'data-ajax' => \structure\StructureUi::urlConnected('/preaccounting/bank:doDecline', $eStructure),
				'post-id' => $eCashflow['id'],
				'post-from' => $from,
				'post-declined' => $eCashflow['declined'] ? 0 : 1,
			], $eCashflow['declined'] === FALSE);
		$h .= '</span>';

		return $h;

	}

}
?>
