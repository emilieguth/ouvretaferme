<?php
namespace asset;

class CsvUi {

	public function getImportFile(\structure\Structure $eStructure, array $import): string {

		\Asset::css('main', 'csv.css');

		['import' => $assets, 'errorsCount' => $errorsCount, 'resumeDate' => $resumeDate, 'resumedCount' => $resumedCount] = $import;
		$warningsCount = $import['warningsCount'] ?? 0;
		$nonAmortizableCount = $import['nonAmortizableCount'] ?? 0;

		$unstarted = s("Un bien mis en service pendant l'exercice n'a encore rien amorti. Laissez le montant déjà amorti à zéro, ou corrigez ses dates.");

		$messages = [
			'accountId' => s("Le <b>numéro de compte</b> n'a pas été retrouvé. Les immobilisations doivent porter un numéro commençant par {assetAccount} or {grantAccount}. Si le vôtre n'existe pas, vous pouvez le créer dans les <link>paramétrages des comptes</link>.", ['link' => '<a href="'.\structure\StructureUi::urlConnected('/account/').'">', 'assetAccount' => \account\AccountSetting::ASSET_GENERAL_CLASS, 'grantAccount' => \account\AccountSetting::GRANT_ASSET_CLASS]),
			'residualValue' => s("La <b>valeur résiduelle</b> n'est pas cohérente avec la valeur d'acquisition"),
			'acquisitionDate' => s("La <b>date d'acquisition</b> n'est pas reconnue"),
			'acquisitionDateFuture' => s("La <b>date d'acquisition</b> doit être dans le passé"),
			'startDate' => s("La <b>date de mise en service</b> n'est pas reconnue ou incohérence avec la date d'acquisition"),
			'startDateFuture' => s("La <b>date de mise en service</b> doit être dans le passé"),
			'economicMode' => s("Le <b>mode d'amortissement économique</b> n'est pas reconnu"),
			'fiscalMode' => s("Le <b>mode d'amortissement fiscal</b> n'est pas reconnu"),
			'economicDuration' => s("La <b>durée d'amortissement économique</b> n'est pas reconnue"),
			'fiscalDuration' => s("La <b>durée d'amortissement fiscal</b> n'est pas reconnue"),
			'economicAmortization' => s("Le <b>montant déjà amorti</b> n'est pas cohérent avec la valeur d'acquisition"),
			'economicAmortizationMissing' => s("Le <b>montant déjà amorti</b> est vide ou nul, alors que ce bien est en service depuis plusieurs exercices et a donc déjà été amorti. L'importer ainsi l'amortirait une seconde fois en entier. Indiquez le montant réellement amorti à la date de reprise."),
			'economicAmortizationEnded' => s("Le <b>montant déjà amorti</b> est inférieur à ce que le plan a amorti, alors que celui-ci est déjà achevé à la date de reprise : le reliquat ne pourrait plus jamais s'amortir. Indiquez le montant réellement amorti, ou corrigez la durée ou la date de mise en service."),
			'economicAmortizationUnstarted' => $unstarted,
			'asset\Asset::economicAmortization.unresumed' => $unstarted,
			'asset\Asset::excessAmortization.unresumed' => s("Un bien mis en service pendant l'exercice n'a encore passé aucun amortissement dérogatoire. Laissez l'amortissement dérogatoire à zéro, ou corrigez ses dates."),
		];

		$h = '';

		if(empty($assets)) {

			$h .= '<div class="util-block-danger">'.s("Votre fichier n'a pu être importé. Consultez la <link>documentation sur l'import des immobilisations</link> pour vous assurer que le fichier correspond bien au modèle.", ['link' => \learning\HelpUi::getLinkOpening(\learning\HelpUi::url('immo-importer'))]).'</div>';

		} else if($errorsCount > 0) {

			$h .= \main\CsvUi::getGlobalErrors($errorsCount, \learning\HelpUi::url('immo-importer'));

		} else {

			$steps = [
				['icon' => 'file-earmark-plus', 'text' => p("<b>L'immobilisation du tableau ci-dessous</b> sera créée dans votre structure.", "<b>Les {value} immobilisations du tableau ci-dessous</b> seront créées dans votre structure.", count($assets))],
			];

			if($resumedCount > 0) {
				$steps[] = ['icon' => 'calendar-check', 'text' => p("<b>La reprise des amortissements</b> du bien mis en service avant cet exercice sera comptabilisée à partir du {date}.", "<b>La reprise des amortissements</b> des {value} biens mis en service avant cet exercice sera comptabilisée à partir du {date}.", $resumedCount, ['date' => \util\DateUi::numeric($resumeDate)])];
			}

			$h .= \main\DesignUi::getWeigh(
				'info',
				'upload',
				p("Importer l'immobilisation", "Importer les {value} immobilisations", count($assets)),
				NULL,
				$steps,
				[],
				TRUE
			);

			$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/asset/csv:doCreateAssets', $eStructure).'" post-id="'.$eStructure['id'].'" post-financial-year="'.$eStructure['eFinancialYear']['id'].'" class="btn btn-secondary" data-waiter="'.s("Importation en cours, merci de patienter...").'">'.p("Importer l'immobilisation", "Importer les {value} immobilisations", count($assets)).'</a>';

		}

		if($warningsCount > 0) {

			$h .= '<div class="util-block-warning">';
				$h .= p(
					"<b>{value} immobilisation</b> a un montant déjà amorti qui s'écarte de l'amortissement théorique attendu : vérifiez la reprise. L'import reste possible.",
					"<b>{value} immobilisations</b> ont un montant déjà amorti qui s'écarte de l'amortissement théorique attendu : vérifiez la reprise. L'import reste possible.",
					$warningsCount
				);
			$h .= '</div>';

		}

		if($nonAmortizableCount > 0) {

			$h .= '<div class="util-block-warning">';
				$h .= p(
					"<b>{value} immobilisation</b> porte un compte qui ne s'amortit pas : elle est reprise sans plan d'amortissement. L'import reste possible.",
					"<b>{value} immobilisations</b> portent un compte qui ne s'amortit pas : elles sont reprises sans plan d'amortissement. L'import reste possible.",
					$nonAmortizableCount
				);
			$h .= '</div>';

		}

		if(empty($assets) === FALSE) {

			$h .= '<div class="util-overflow-lg">';

				$h .= '<table class="tr-even tr-hover">';

					$h .= '<thead>';
						$h .= '<tr>';
							$h .= '<th>'.s("Immobilisation").'</th>';
							$h .= '<th>'.s("Numéro de compte").'</th>';
							$h .= '<th class="text-end">'.s("Valeur").'</th>';
							$h .= '<th class="text-end">'.s("Valeur résiduelle").'</th>';
							$h .= '<th class="text-center">'.s("Date d'acquisition").'</th>';
							$h .= '<th class="text-center">'.s("Date de mise en service").'</th>';
							$h .= '<th class="text-center">'.s("Mode d'amortissement<br />Éco/Fiscal").'</th>';
							$h .= '<th class="text-center">'.s("Durée d'amortissement<br />Éco/Fiscal (en mois)").'</th>';
							$h .= '<th class="text-center">'.s("Montant déjà amorti").'</th>';
						$h .= '</tr>';
					$h .= '</thead>';

					$h .= '<tbody>';

						foreach($assets as $asset) {

							if($asset['errors']) {
								$rowClass = 'csv-error';
							} else if(
								($asset['amortizationWarning'] ?? NULL) !== NULL or
								($asset['nonAmortizableAccount'] ?? NULL) !== NULL
							) {
								$rowClass = 'csv-warning';
							} else {
								$rowClass = '';
							}
							$h .= '<tr class="'.$rowClass.'">';

								$h .= '<td>';
									$h .= encode($asset['description']);
								$h .= '</td>';

								$h .= '<td>';

									if(in_array('accountId', $asset['errors'])) {
										$h .= $this->displayDanger($asset['account']);
									} else {
										$h .= encode($asset['account']);
									}

								$h .= '</td>';

								$h .= '<td class="text-end">';
									if(count($asset['errors']) > 0 and array_find($asset['errors'], fn($value) => str_contains($value, 'value')) !== NULL) {
										$h .= $this->displayDanger(encode($asset['value']));
									} else {
										$h .= \util\TextUi::money($asset['value']);
									}
								$h .= '</td>';

								$h .= '<td class="text-end">';
									if(count($asset['errors']) > 0 and array_find($asset['errors'], fn($value) => str_contains($value, 'residualValue')) !== NULL) {
										$h .= $this->displayDanger(encode($asset['residualValue']));
									} else {
										$h .= \util\TextUi::money($asset['residualValue']);
									}
								$h .= '</td>';

								$h .= '<td class="text-center">';
									if(count($asset['errors']) > 0 and array_find($asset['errors'], fn($value) => str_contains($value, 'acquisitionDate')) !== NULL) {
										$h .= $this->displayDanger(encode($asset['acquisitionDate']));
									} else {
										$h .= $this->displayDate($asset['acquisitionDate']);
									}
								$h .= '</td>';

								$h .= '<td class="text-center">';
									if(count($asset['errors']) > 0 and array_find($asset['errors'], fn($value) => str_contains($value, 'startDate')) !== NULL) {
										$h .= $this->displayDanger(encode($asset['startDate']));
									} else {
										$h .= $this->displayDate($asset['startDate']);
									}
								$h .= '</td>';

								$h .= '<td class="text-center">';
									$economicMode = match($asset['economicMode']) {
											AssetElement::LINEAR => s("L"),
											AssetElement::DEGRESSIVE => s("D"),
											AssetElement::WITHOUT => s("S"),
											default => '?'
										};
									if(count($asset['errors']) > 0 and array_find($asset['errors'], fn($value) => str_contains($value, 'economicMode')) !== NULL) {
										$h .= $this->displayDanger(encode($economicMode));
									} else {
										$h .= encode($economicMode);
									}
									$h .= '/';
									$fiscalMode = match($asset['fiscalMode']) {
											AssetElement::LINEAR => s("L"),
											AssetElement::DEGRESSIVE => s("D"),
											AssetElement::WITHOUT => s("S"),
											default => '?'
										};
									if(count($asset['errors']) > 0 and array_find($asset['errors'], fn($value) => str_contains($value, 'fiscalMode')) !== NULL) {
										$h .= $this->displayDanger(encode($fiscalMode));
									} else {
										$h .= encode($fiscalMode);
									}
								$h .= '</td>';

								$h .= '<td class="text-center">';
									if(count($asset['errors']) > 0 and array_find($asset['errors'], fn($value) => str_contains($value, 'economicDuration')) !== NULL) {
										$h .= $this->displayDanger(encode($asset['economicDuration']));
									} else {
										$h .= encode($asset['economicDuration']);
									}
									$h .= '/';
									if(count($asset['errors']) > 0 and array_find($asset['errors'], fn($value) => str_contains($value, 'fiscalDuration')) !== NULL) {
										$h .= $this->displayDanger(encode($asset['fiscalDuration']));
									} else {
										$h .= encode($asset['fiscalDuration']);
									}
								$h .= '</td>';


								$h .= '<td class="text-end">';
									if(count($asset['errors']) > 0 and array_find($asset['errors'], fn($value) => str_contains($value, 'economicAmortization')) !== NULL) {
										$h .= $this->displayDanger(\util\TextUi::money($asset['economicAmortization']));
									} else if(($asset['amortizationWarning'] ?? NULL) !== NULL) {
										$h .= $this->displayWarning(\util\TextUi::money($asset['economicAmortization']));
									} else {
										$h .= \util\TextUi::money($asset['economicAmortization']);
									}
								$h .= '</td>';

							$h .= '</tr>';

							if($asset['errors']) {
								$h .= '<tr>';
									$h .= '<td colspan="9">';
										$h .= '<ul>';
											foreach($asset['errors'] as $error) {
												$h .= '<li>';
													if(isset($messages[$error])) {
														$h .= $messages[$error];
													} else {
														$h .= \util\TextUi::error($error);
													}
												$h .= '</li>';
											}
										$h .= '</ul>';
									$h .= '</td>';
								$h .= '</tr>';
							} else if(($asset['nonAmortizableAccount'] ?? NULL) !== NULL) {
								$h .= '<tr>';
									$h .= '<td colspan="9">';
										$h .= '<span class="color-warning">'.s("Le compte {value} n'est pas amortissable : cette immobilisation est reprise sans plan d'amortissement, la durée de votre fichier est ignorée.", '<b>'.encode($asset['nonAmortizableAccount']).'</b>').'</span>';
									$h .= '</td>';
								$h .= '</tr>';
							} else if(($asset['amortizationWarning'] ?? NULL) !== NULL) {
								$h .= '<tr>';
									$h .= '<td colspan="9">';
										$h .= '<span class="color-warning">'.s("Montant déjà amorti saisi <b>{value}</b>", \util\TextUi::money($asset['economicAmortization'])).' — '.s("amortissement théorique attendu à la reprise <b>≈ {value}</b>. Vérifiez la cohérence de la reprise.", \util\TextUi::money($asset['amortizationWarning'])).'</span>';
									$h .= '</td>';
								$h .= '</tr>';
							}

						}

					$h .= '</tbody>';
				$h .= '</table>';

			$h .= '</div>';
		}

		return $h;

	}

	/** La colonne du fichier est facultative, DateUi::numeric() n'accepte pas son absence. */
	public function displayDate(?string $date): string {

		return $date === NULL ? '-' : \util\DateUi::numeric($date);

	}

	public function displayDanger(mixed $text): string {

		return '<span class="color-danger">'.encode($text).'</span>';

	}

	public function displayWarning(mixed $text): string {

		return '<span class="color-warning">'.encode($text).'</span>';

	}

	/** Les colonnes de l'import des immobilisations, présentées par une leçon de l'aide (`{{colonnes:…}}`). */
	public static function getImportAssetsDataList(): array {

		$list = [
			[
				s("Numéro de compte").' '.\util\FormUi::asterisk(),
				'account',
				s("Le numéro de compte auquel correspond votre immobilisation"),
				2154
			],
			[
				s("Libellé").' '.\util\FormUi::asterisk(),
				'description',
				s("Le nom de votre immobilisation"),
				s("Irrigation")
			],
			[
				s("Valeur d'acquisition").' '.\util\FormUi::asterisk(),
				'value',
				s("Le prix de l'acquisition de votre immobilisation, sur lequel sont basés les calculs d'amortissement"),
				1244.35
			],
			[
				s("Mode d'amortissement économique").' '.\util\FormUi::asterisk(),
				'economic_mode',
				s("Les valeurs possibles :").
				'<ul>'.
					'<li>'.s("{value} ou {value2} → Sans amortissement", ['value' => '<span class="util-literal">'.s("S").'</span>', 'value2' => '<span class="util-literal">'.s("Sans").'</span>']).'</li>'.
					'<li>'.s("{value} ou {value2} → Linéaire", ['value' => '<span class="util-literal">'.s("L").'</span>', 'value2' => '<span class="util-literal">'.s("LIN").'</span>']).'</li>'.
					'<li>'.s("{value} ou {value2} → Dégressif", ['value' => '<span class="util-literal">'.s("D").'</span>', 'value2' => '<span class="util-literal">'.s("DEG").'</span>']).'</li>'.
				'</ul>',
				'L'
			],
			[
				s("Durée d'amortissement économique").' '.\util\FormUi::asterisk(),
				'economic_duration',
				s("La durée de l'amortissement économique, exprimée en mois"),
				120
			],
			[
				s("Montant déjà amorti").' '.\util\FormUi::asterisk(),
				'economic_amortization',
				s("Ce qui a déjà été amorti jusqu'à la réintégration dans {siteName}"),
				1000
			],
			[
				s("Mode d'amortissement fiscal"),
				'fiscal_mode',
				s("Les valeurs possibles sont les mêmes que pour le mode d'amortissement économique. Si cette donnée n'est pas indiquée, c'est le mode d'amortissement économique qui sera utilisé"),
				'L'
			],
			[
				s("Durée d'amortissement fiscal"),
				'fiscal_duration',
				s("La durée de l'amortissement fiscal, exprimée en mois. Si cette donnée n'est pas indiquée, c'est la durée de l'amortissement économique qui sera utilisée."),
				120
			],
			[
				s("Date d'acquisition").' '.\util\FormUi::asterisk(),
				'acquisition_date',
				s("Date d'acquisition de l'immobilisation"),
				'2025-04-03'
			],
			[
				s("Date de mise en service"),
				'start_date',
				s("Date de mise en service. Si cette donnée n'est pas indiquée, c'est la date d'acquisition qui sera utilisée.<br />{value} Attention aux acquisitions au 31/12 avec mise en service le 01/01 de l'année suivante : la date de mise en service est importante pour ne démarrer l'amortissement que l'année de la mise en service.", \Asset::icon('exclamation-triangle')),
				'2025-04-03'
			],
			[
				s("Valeur résiduelle"),
				'residual_value',
				s("La valeur résiduelle du bien, à 0 si l'information n'est pas indiquée."),
				90
			],
			[
				s("Solde des amortissements dérogatoires"),
				'excess_amortization',
				s("Le solde du compte 145 pour ce bien à la réintégration dans {siteName} : dotations dérogatoires moins reprises déjà constatées. Colonne facultative, les fichiers sans elle restent importables."),
				250
			],
		];

		return $list;

	}

}
