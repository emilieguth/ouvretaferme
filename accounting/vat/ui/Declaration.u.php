<?php
namespace vat;

class DeclarationUi {

	public function __construct() {
	}

	public function getHistory(\structure\Structure $eStructure, \Collection $cDeclaration, array $allPeriods, bool $withAccounted): string {

		$h = '<div class="stick-sm util-overflow-sm">';
			$h .= '<table class="tr-even tr-hover">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Période déclarée").'</th>';
						$h .= '<th>'.s("Date limite").'</th>';
						$h .= '<th class="text-center">'.s("Statut").'</th>';
						$h .= '<th class="text-center">'.s("Création").'</th>';
						$h .= '<th class="text-center">'.s("Crédit ou TVA à payer").'</th>';
						$h .= '<th class="text-end">'.s("Résultat net").'</th>';
						$h .= '<th class="text-center">'.s("Déclaration").'</th>';
						if($withAccounted) {
							$h .= '<th class="text-center">'.s("Comptabilisée").'</th>';
						}
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($allPeriods as $period) {

						$eDeclaration = $cDeclaration->find(fn($e) => $e['from'] === $period['from'] and $e['to'] === $period['to'])->first() ?? new Declaration();

						$h .= '<tr class="';
							if($period['to'] > \Clock::date()) {
								$h .= 'vat-history-not-passed';
							}
						$h .= '">';
							$h .= '<td>';
								$text = s("{startDate} au {endDate}",
									['startDate' => \util\DateUi::numeric($period['from']), 'endDate' => \util\DateUi::numeric($period['to'])]
								);
								if($eDeclaration->empty()) {
									$h .= $text;
								} else {
									$h .= '<a href="'.\structure\StructureUi::urlConnected('/declaration-de-tva', $eStructure).'&from='.$period['from'].'&tab=cerfa&id='.$eDeclaration['id'].'">';
										$h .= $text;
									$h .= '</a>';
								}
							$h .= '</td>';
							$h .= '<td class="';
								if($eDeclaration->notEmpty() and $eDeclaration->isLate()) {
									$h .= 'color-danger';
								} else if($eDeclaration->empty() and $period['limit'] < date('Y-m-d', \Clock::shift(\vat\VatSetting::DELAY_UPDATABLE_AFTER_LIMIT_IN_DAYS.' days ago'))) {
									$h .= 'color-warning';
								}
								$h .= '">';
								$h .= \util\DateUi::numeric($period['limit']);
							$h .= '</td>';
							$h .= '<td class="text-center">';
								if($eDeclaration->notEmpty()) {
									$h .= encode(self::p('status')->values[$eDeclaration['status']]);
								} else {
									if($period['from'] <= \Clock::date() and $period['to'] >= \Clock::date()) {
										$h .= s("En cours...");
									}
								}
							$h .= '</td>';
							$h .= '<td class="text-center">';
								if($eDeclaration->empty()) {
									$h .= '-';
								} else {
									$h .= \util\DateUi::numeric($eDeclaration['createdAt']);
									$h .= '<div class="font-sm">('.s("par {value}", $eDeclaration['createdBy']->getName()).')</div>';
								}
							$h .= '</td>';
							$h .= '<td class="text-center">';
								if($eDeclaration->empty() or isset($eDeclaration['data']['0705']) === FALSE) {
									$h .= '-';
								} else {
									if((int)$eDeclaration['data']['0705'] > 0) {
										$h .= s("Crédit de TVA");
									} else {
										$h .= s("TVA à payer");
									}
								}
							$h .= '</td>';
							$h .= '<td class="text-end">';
								if($eDeclaration->empty() or isset($eDeclaration['data']['0705']) === FALSE) {
									$h .= '-';
								} else {
									if((int)$eDeclaration['data']['0705'] > 0) {
										$h .= \util\TextUi::money($eDeclaration['data']['0705']);
									} else {
										$h .= \util\TextUi::money($eDeclaration['data']['8900']);
									}
								}
							$h .= '</td>';
							$h .= '<td class="text-center">';
								if($eDeclaration->empty()) {
									$h .= '-';
								} else {
									if($eDeclaration['declaredAt'] !== NULL) {
										$h .= \util\DateUi::numeric($eDeclaration['declaredAt']);
										$h .= '<div class="font-sm">('.s("par {value}", $eDeclaration['declaredBy']->getName()).')</div>';
									}
								}
							$h .= '</td>';
							if($withAccounted) {
								$h .= '<td class="text-center">';
									// Au livre des recettes, une déclaration ne se comptabilise pas (Declaration::acceptAccount())
									if($eDeclaration->empty() or $eDeclaration['financialYear']->isCashReceipts()) {
										$h .= '-';
									} else if($eDeclaration['accountedAt'] === NULL) {
										$h .= s("Non");
										if($eDeclaration->acceptAccount()) {
											$h .= '<br /><a class="btn btn-xs btn-outline-primary" href="'.\structure\StructureUi::urlConnected('/etats-financiers/declaration-de-tva/operations', $eStructure).'&id='.$eDeclaration['id'].'">'.s("Voir les écritures proposées").'</a>';
										}
									} else {
										$h .= \util\DateUi::numeric($eDeclaration['accountedAt']);
										$h .= '<div class="font-sm">('.s("par {value}", $eDeclaration['accountedBy']->getName()).')</div>';
										$h .= '<a class="font-sm" href="'.\structure\StructureUi::urlConnected('/etats-financiers/declaration-de-tva/operations', $eStructure).'&id='.$eDeclaration['id'].'">'.s("Revoir les écritures proposées").'</a>';
									}
								$h .= '</td>';
							}
						$h .= '</tr>';

					}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;
	}

	/**
	 * Les cases d'un refus d'envoi, chacune par son lieu sur le formulaire : sa ligne, ou pour une colonne du cadre des
	 * accises que le formulaire ne repère pas, ce qu'elle porte.
	 *
	 * @param array $places Couples [case, ligne], la ligne vide pour une case sans repère
	 */
	public static function getPlaces(array $places): string {

		$names = array_map(fn(array $place) => ($place[1] !== '')
			? s("à la ligne {line}", ['line' => $place[1]])
			: match($place[0]) {
				'electricite' => s("au crédit d'accise constaté sur l'électricité"),
				'gaz' => s("au crédit d'accise constaté sur les gaz naturels"),
				'charbon' => s("au crédit d'accise constaté sur les charbons"),
				'others' => s("au crédit d'accise constaté sur les autres produits énergétiques"),
				'electricite-majoration' => s("à la majoration du crédit constaté sur l'électricité"),
				'gaz-majoration' => s("à la majoration du crédit constaté sur les gaz naturels"),
				'charbon-majoration' => s("à la majoration du crédit constaté sur les charbons"),
				'total' => s("au total du crédit d'accise constaté"),
			}, $places);

		$last = array_pop($names);

		return ($names === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $names), 'last' => $last]);

	}

	/**
	 * La ligne que le paramétrage de la TVA pose sur les déclarations touchées par un changement daté qui en
	 * remplace d'autres. Un changement d'historique ne réécrit aucune déclaration, et leur calcul lit le journal.
	 */
	public static function getWeighConsequences(\Collection $cDeclaration): array {

		if($cDeclaration->empty()) {
			return [];
		}

		$period = fn(Declaration $eDeclaration) => s("du {from} au {to}", [
			'from' => \util\DateUi::numeric($eDeclaration['from'], \util\DateUi::DATE),
			'to' => \util\DateUi::numeric($eDeclaration['to'], \util\DateUi::DATE),
		]);

		$periods = [];
		$periodsBlocked = [];
		$years = [];

		foreach($cDeclaration as $eDeclaration) {

			$periods[] = $period($eDeclaration);

			if($eDeclaration['blocked']) {
				$periodsBlocked[] = $period($eDeclaration);
			}

			$years[] = substr($eDeclaration['from'], 0, 4);
			$years[] = substr($eDeclaration['to'], 0, 4);

		}

		$number = count($periods);

		if($number === 1) {
			$periodAll = $periods[0];
		} else if(count(array_unique($years)) === 1) {
			$periodAll = s("de {year}", ['year' => $years[0]]);
		} else {
			$periodAll = s("du {from} au {to}", [
				'from' => \util\DateUi::numeric($cDeclaration->first()['from'], \util\DateUi::DATE),
				'to' => \util\DateUi::numeric($cDeclaration->last()['to'], \util\DateUi::DATE),
			]);
		}

		$text = p("<b>Votre déclaration de TVA {period}</b> restera établie avec l'ancien réglage", "<b>Vos {value} déclarations de TVA {period}</b> resteront établies avec l'ancien réglage", $number, ['period' => $periodAll]);

		$text .= match(count($periodsBlocked)) {
			0 => '.',
			$number => p(", et ne pourra plus être passée en comptabilité.", ", et aucune ne pourra plus être passée en comptabilité.", $number),
			1 => s(", et celle {period}, pas encore passée en comptabilité, ne pourra plus l'être.", ['period' => $periodsBlocked[0]]),
			default => s(", et celles {periods}, pas encore passées en comptabilité, ne pourront plus l'être.", ['periods' => \structure\ConfigurationUi::getEnumeration($periodsBlocked)]),
		};

		return [
			['icon' => 'exclamation-triangle', 'alert' => TRUE, 'text' => $text],
		];

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Declaration::model()->describer($property, [
			'status' => s("Statut"),
			'cerfa' => s("Cerfa"),
			'createdAt' => s("Créée le"),
			'createdBy' => s("Créée par"),
			'updatedAt' => s("Modifiée le"),
			'declaredAt' => s("Marquée \"déclarée\" le"),
			'declaredBy' => s("Marquée \"déclarée\" par"),
			'refundEvent' => s("Cession, cessation, décès ou entrée dans un groupe TVA"),
			'refundApplicant' => s("Demandeur"),
			'refundQuality' => s("Qualité"),
			'refundMethod' => s("Remboursement"),
			'refundBankAccount' => s("Compte à créditer"),
			'refundPlace' => s("Fait à"),
		]);

		switch($property) {

			case 'refundEvent' :
				$d->values = [
					Declaration::TRANSFER => s("Cession"),
					Declaration::CESSATION => s("Cessation"),
					Declaration::DEATH => s("Décès"),
					Declaration::VAT_GROUP => s("Entrée dans un groupe TVA"),
				];
				$d->field = 'select';
				$d->placeholder = s("Aucun");
				$d->wrapper = 'refundEvent refundEventDate';
				$d->after = fn(\util\FormUi $form, Declaration $e) => $form->date('refundEventDate', $e['refundEventDate'], ['class' => 'mt-1'.($e['refundEvent'] === NULL ? ' hide' : '')]);
				break;

			case 'refundApplicant' :
				$d->placeholder = s("Nom et prénom");
				break;

			case 'refundQuality' :
				$d->placeholder = s("Gérant, associé, exploitant...");
				break;

			case 'refundMethod' :
				$d->field = 'radio';
				$d->values = [
					Declaration::BANK => s("Versement sur le compte bancaire"),
					Declaration::IMPUTATION => s("Imputation sur une échéance future (formulaire 3516)"),
				];
				$d->attributes = ['required' => TRUE];
				break;

			case 'refundBankAccount' :
				new \bank\BankAccountUi()->query($d);
				$d->wrapper = 'refundBankAccount';
				break;

			case 'cerfa' :
				$d->values = [
					Declaration::CA12 => s("CA12"),
					Declaration::CA12A => s("CA12A"),
					Declaration::CA3 => s("CA3"),
				];
				break;

			case 'status':
				$d->values = [
					Declaration::DECLARED => s("Déclarée"),
					Declaration::DRAFT => s("Brouillon"),
					Declaration::ACCOUNTED => s("Comptabilisée"),
					Declaration::PAID => s("Payée"),
				];
				break;


		}

		return $d;

	}

}

?>
