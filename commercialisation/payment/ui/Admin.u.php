<?php
namespace payment;

Class AdminUi {

	public function __construct() {
		\Asset::css('structure', 'admin.css');
	}

	/**
	 * Display form with default conditions
	 *
	 */
	public function getSearch(\Search $search, \Collection $cMethod, int $count) {

		$form = new \util\FormUi();

		$h = $form->openAjax('/payment/admin/', ['method' => 'get', 'class' => 'util-search']);

			$h .= $form->searchField($form->text('name', $search->get('name'), ['placeholder' => s("Nom de la structure")]));
			$values = $cMethod->makeArray(function(Method $eMethod, &$key) {
				$key = $eMethod['fqn'];
				return $eMethod['name'];
			});
			$values[AdminLib::METHOD_CUSTOM] = s("Moyen personnalisé");
			$h .= $form->searchField($form->select('method', $values, $search->get('method'), ['placeholder' => s("Tous les moyens de paiement")]));

			$h .= $form->searchSubmit('/payment/admin/', $search->notEmpty(), $count);

		$h .= $form->close();

		return $h;

	}

	public function displayPayments(\Collection $cPayment, int $nPayment, int $page, \Search $search): string {

		if($nPayment === 0) {
			return \main\DesignUi::getBlockEmpty(s("Il n'y a aucun paiement à afficher"));
		}

		$h = '<div class="util-overflow-xs stick-sm">';

			$h .= '<table class="tr-hover">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th class="text-center">'.$search->linkSort('m1_id', '#', SORT_DESC).'</th>';
						$h .= '<th>'.s("Structure").'</th>';
						$h .= '<th>'.s("Client").'</th>';
						$h .= '<th>'.s("Source").'</th>';
						$h .= '<th class="text-end">'.s("Montant").'</th>';
						$h .= '<th>'.s("Moyen de paiement").'</th>';
						$h .= '<th>'.s("Statut").'</th>';
						$h .= '<th>'.$search->linkSort('m1_paidAt', s("Date de paiement")).'</th>';
						$h .= '<th>'.$search->linkSort('m1_createdAt', s("Date de création")).'</th>';
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';
				foreach($cPayment as $ePayment) {

					$h .= '<tr class="payment-admin-status-'.$ePayment['status'].'" style="border-bottom: 1px solid var(--border);">';
						$h .= '<td class="text-center">'.$ePayment['id'].'</td>';
						$h .= '<td>';
							$h .= '<a href="/structure/admin/?id='.$ePayment['structure']['id'].'">';
								$h .= \structure\StructureUi::getAdminName($ePayment['structure']);
							$h .= '</a>';
						$h .= '</td>';
						$h .= '<td>'.encode($ePayment['customer']->getName()).'</td>';
						$h .= '<td>';
							switch($ePayment['source']) {
								case Payment::SALE:
									$h .= s("Vente n°{value}", $ePayment['sale']['document']);
									break;

								case Payment::INVOICE:
									$h .= s("Facture {value}", $ePayment['invoice']['number']);
									break;

								case Payment::INVOICING:
									$h .= s("Facture électronique");
									break;

								case Payment::WALLET:
									$h .= s("Cagnotte");
									break;
							};
						$h .= '</td>';
						$h .= '<td class="text-end">';
							if($ePayment['amountIncludingVat'] !== NULL) {
								$h .= \util\TextUi::money($ePayment['amountIncludingVat']);
							}
						$h .= '</td>';
						$h .= '<td>'.encode($ePayment['methodName']).'</td>';
						$h .= '<td>'.PaymentUi::p('status')->values[$ePayment['status']].'</td>';
						$h .= '<td>';
							if($ePayment['paidAt'] !== NULL) {
								$h .= \util\DateUi::numeric($ePayment['paidAt']);
							}
						$h .= '</td>';
						$h .= '<td>'.\util\DateUi::numeric($ePayment['createdAt']).'</td>';
						$h .= '<td>';
						$h .= '</td>';
					$h .= '</tr>';
				}
				$h .= '</tbody>';
			$h .= '</table>';

		$h .= '</div>';

		$h .= \util\TextUi::pagination($page, $nPayment / 100);

		return $h;
	}

}
