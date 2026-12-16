<?php
namespace overview;

/**
 * Le résultat de l'activité annexe à l'écran et en PDF (bout 4 du chantier multi-activités, direction A de
 * la planche) : une synthèse avec une colonne par catégorie qui a des mouvements, et une colonne pour l'annexe
 * entière dès qu'il y en a deux, puis les comptes au numéro exact.
 *
 * Le chiffre qui compte pour le rattachement est celui de l'annexe entière (BOI-BA-CHAMP-10-40 § 360) : il a
 * sa colonne, mise en avant, plutôt qu'un total à refaire de tête. Une seule catégorie n'a pas de colonne de
 * total, qui la répéterait.
 *
 * Les textes disent ce que l'écran ne peut pas montrer : ce que le résultat compte, la règle propre à la forme
 * (B4-7), la conséquence d'un déficit pour une entreprise individuelle (B4-6), et l'écart avec le compte de
 * résultat sur les dotations d'un exercice ouvert (B4-A2). Aucun badge Provisoire à l'écran, comme au compte
 * de résultat voisin (B4-A3) ; le PDF garde son titre provisoire.
 *
 * La part des dotations des immobilisations affectées (bout 5, option 1 de la planche) tient une ligne dans les
 * charges, puis une table des fiches avec leur lien : les comptes restent des comptes.
 */
class AncillaryResultUi {

	public function display(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $result): string {

		if($result['hasContent'] === FALSE) {
			return $this->getEmpty($eStructure, $eFinancialYear);
		}

		if($result['categories'] === [] and $result['hasAssets'] === FALSE) {
			return \main\DesignUi::getBlockEmpty(s("Aucune écriture n'a encore été passée sur les comptes de l'activité annexe pour cet exercice"));
		}

		$h = $this->getSummary($result);

		if($this->isDeficit($result)) {
			$h .= \main\DesignUi::getCallout('info', '<p>'.self::getDeficit().'</p>');
		}

		$content = '';

		foreach($this->getNotes($eStructure, $eFinancialYear, $result, TRUE) as $note) {
			$content .= '<p>'.$note.'</p>';
		}

		$h .= \main\DesignUi::getCallout('info', $content);

		$h .= '<h3 class="mt-2">'.s("Les comptes").'</h3>';
		$h .= $this->getAccounts($result);

		if($result['hasAssets']) {
			$h .= '<h3 class="mt-2">'.s("Les immobilisations affectées").'</h3>';
			$h .= $this->getAssets($eStructure, $result);
		}

		if($result['hasShares']) {
			$h .= '<h3 class="mt-2">'.s("Les charges partagées").'</h3>';
			$h .= $this->getShares($result);
		}

		return $h;

	}

	/** Sans aucun compte rangé, rien ne se calcule : le geste qui manque est de les ranger (CL-01). Sur un exercice où le rangement est impossible, la phrase inviterait à un geste fermé, seul le titre reste (B4-A14). */
	private function getEmpty(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {

		if($eFinancialYear['canUpdateIncomeCategory']) {
			return \main\DesignUi::getBlockEmpty(
				s("Aucun compte de l'activité annexe"),
				s("Pour calculer ce résultat, activez l'activité annexe pour les comptes de produits et de charges qui la concernent, puis choisissez leur catégorie de revenu."),
				'<a href="'.self::urlRange($eStructure, $eFinancialYear).'" class="btn btn-primary">'.s("Choisir les comptes").'</a>'
			);
		} else {
			return \main\DesignUi::getBlockEmpty(s("Aucun compte de l'activité annexe"));
		}

	}

	private function getSummary(array $result): string {

		$columns = $this->getColumns($result);

		$h = '<div class="stick-sm">';
			$h .= '<table class="tr-hover">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th></th>';
						foreach($columns as $category => $amounts) {
							$h .= '<th class="text-end">'.$this->getColumnName($category).'</th>';
						}
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';
					foreach(self::getLines() as $key => [$name, $class]) {
						$h .= '<tr'.($class === '' ? '' : ' class="'.$class.'"').'>';
							$h .= '<td>'.$name.'</td>';
							foreach($columns as $category => $amounts) {
								$h .= '<td class="text-end td-min-content'.($category === '' ? ' t-highlight' : '').'">'.\util\TextUi::money($amounts[$key]).'</td>';
							}
						$h .= '</tr>';
					}
				$h .= '</tbody>';

			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une ligne de groupe porte sa propre cellule de catégorie masquée sur mobile, plutôt qu'un `colspan` qui la
	 * compterait : masquée, la colonne laisserait sinon une cellule fantôme sous le libellé (`maquette/ui.md`).
	 */
	private function getAccounts(array $result): string {

		$hasCategory = (count($result['categories']) > 1);

		$h = '<div class="stick-sm">';
			$h .= '<table class="tr-hover">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th class="td-min-content">'.s("Compte").'</th>';
						$h .= '<th>'.s("Libellé").'</th>';
						if($hasCategory) {
							$h .= '<th class="hide-sm-down">'.s("Catégorie").'</th>';
						}
						$h .= '<th class="text-end td-min-content">'.s("Montant").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				foreach(self::getGroups() as $side => $name) {

					$h .= '<tbody class="tbody-group tbody-group-head">';
						$h .= '<tr class="tr-title">';
							$h .= '<td colspan="2">'.$name.'</td>';
							if($hasCategory) {
								$h .= '<td class="hide-sm-down"></td>';
							}
							$h .= '<td class="text-end td-min-content">'.\util\TextUi::money($result['total'][$side]).'</td>';
						$h .= '</tr>';
					$h .= '</tbody>';

					$hasAssetsLine = ($side === 'charges' and $result['hasAssets']);
					$hasSharesLine = ($side === 'charges' and $result['hasShares']);

					if($result[$side] === [] and $hasAssetsLine === FALSE and $hasSharesLine === FALSE) {
						continue;
					}

					$h .= '<tbody class="tbody-group-sub">';
						foreach($result[$side] as $account) {
							$h .= '<tr class="tr-sub">';
								$h .= '<td class="td-min-content">'.encode($account['class']).'</td>';
								$h .= '<td>';
									$h .= encode($account['description']);
									if($account['isCounted'] === FALSE) {
										$h .= '<div class="util-annotation">'.self::getNotCounted().'</div>';
									}
								$h .= '</td>';
								if($hasCategory) {
									$h .= '<td class="hide-sm-down">'.\journal\IncomeBookUi::getCategoryName($account['category']).'</td>';
								}
								$h .= '<td class="text-end td-min-content'.($account['isCounted'] ? '' : ' color-muted').'">'.\util\TextUi::money($account['amount']).'</td>';
							$h .= '</tr>';
						}
						if($hasAssetsLine) {
							$h .= '<tr class="tr-sub">';
								$h .= '<td class="td-min-content"></td>';
								$h .= '<td>'.self::getAssetsLine().'</td>';
								if($hasCategory) {
									$h .= '<td class="hide-sm-down"></td>';
								}
								$h .= '<td class="text-end td-min-content">'.\util\TextUi::money($result['assetsTotal']).'</td>';
							$h .= '</tr>';
						}
						if($hasSharesLine) {
							$h .= '<tr class="tr-sub">';
								$h .= '<td class="td-min-content"></td>';
								$h .= '<td>'.self::getSharesLine().'</td>';
								if($hasCategory) {
									$h .= '<td class="hide-sm-down"></td>';
								}
								$h .= '<td class="text-end td-min-content">'.\util\TextUi::money($result['sharesTotal']).'</td>';
							$h .= '</tr>';
						}
					$h .= '</tbody>';

				}

			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	/** La colonne de la dotation, qui ne fait qu'expliquer le montant, laisse la place sur mobile. */
	private function getAssets(\structure\Structure $eStructure, array $result): string {

		$hasCategory = (count($result['categories']) > 1);

		$h = '<div class="stick-sm">';
			$h .= '<table class="tr-hover">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Immobilisation").'</th>';
						if($hasCategory) {
							$h .= '<th class="hide-sm-down">'.s("Catégorie").'</th>';
						}
						$h .= '<th class="text-end td-min-content hide-sm-down">'.s("Dotation").'</th>';
						$h .= '<th class="text-end td-min-content">'.s("Part").'</th>';
						$h .= '<th class="text-end td-min-content">'.s("Montant").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';
					foreach($result['assets'] as $asset) {
						$h .= '<tr>';
							$h .= '<td><a href="'.\structure\StructureUi::urlConnected('/immobilisation/'.$asset['asset']['id'], $eStructure).'">'.encode($asset['asset']['description']).'</a></td>';
							if($hasCategory) {
								$h .= '<td class="hide-sm-down">'.\journal\IncomeBookUi::getCategoryName($asset['category']).'</td>';
							}
							$h .= '<td class="text-end td-min-content hide-sm-down">'.\util\TextUi::money($asset['amortization']).'</td>';
							$h .= '<td class="text-end td-min-content">'.self::getPercent($asset['partPercent']).'</td>';
							$h .= '<td class="text-end td-min-content">'.\util\TextUi::money($asset['amount']).'</td>';
						$h .= '</tr>';
					}
					$h .= '<tr class="tr-bold">';
						$h .= '<td>'.s("Total").'</td>';
						if($hasCategory) {
							$h .= '<td class="hide-sm-down"></td>';
						}
						$h .= '<td class="hide-sm-down"></td>';
						$h .= '<td></td>';
						$h .= '<td class="text-end td-min-content">'.\util\TextUi::money($result['assetsTotal']).'</td>';
					$h .= '</tr>';
				$h .= '</tbody>';

			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	/** Le solde, qui ne fait qu'expliquer le montant, laisse la place sur mobile, comme la dotation d'une fiche. */
	private function getShares(array $result): string {

		$hasCategory = (count($result['categories']) > 1);

		$h = '<div class="stick-sm">';
			$h .= '<table class="tr-hover">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th class="td-min-content">'.s("Compte").'</th>';
						$h .= '<th>'.s("Libellé").'</th>';
						if($hasCategory) {
							$h .= '<th class="hide-sm-down">'.s("Catégorie").'</th>';
						}
						$h .= '<th class="text-end td-min-content hide-sm-down">'.s("Solde").'</th>';
						$h .= '<th class="text-end td-min-content">'.s("Part").'</th>';
						$h .= '<th class="text-end td-min-content">'.s("Montant").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';
					foreach($result['shares'] as $share) {
						$h .= '<tr>';
							$h .= '<td class="td-min-content">'.encode($share['class']).'</td>';
							$h .= '<td>'.encode($share['description']).'</td>';
							if($hasCategory) {
								$h .= '<td class="hide-sm-down">'.\journal\IncomeBookUi::getCategoryName($share['category']).'</td>';
							}
							$h .= '<td class="text-end td-min-content hide-sm-down">'.\util\TextUi::money($share['balance']).'</td>';
							$h .= '<td class="text-end td-min-content">'.self::getPercent($share['partPercent']).'</td>';
							$h .= '<td class="text-end td-min-content">'.\util\TextUi::money($share['amount']).'</td>';
						$h .= '</tr>';
					}
					$h .= '<tr class="tr-bold">';
						$h .= '<td colspan="2">'.s("Total").'</td>';
						if($hasCategory) {
							$h .= '<td class="hide-sm-down"></td>';
						}
						$h .= '<td class="hide-sm-down"></td>';
						$h .= '<td></td>';
						$h .= '<td class="text-end td-min-content">'.\util\TextUi::money($result['sharesTotal']).'</td>';
					$h .= '</tr>';
				$h .= '</tbody>';

			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	public function getPdf(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $result): string {

		\Asset::css('financialYear', 'pdf.css');

		$title = new \financialYear\PdfUi()->getTitle(\financialYear\DocumentLib::ANCILLARY_RESULT, $result['isProvisional']);

		$h = \main\PdfUi::getHeader();
		$h .= \main\PdfUi::getStructure($eStructure, $title, new \financialYear\PdfUi()->getPeriod($eStructure, $eFinancialYear));

		if($result['categories'] === [] and $result['hasAssets'] === FALSE) {

			$h .= '<div class="pdf-note">'.s("Aucune écriture n'a encore été passée sur les comptes de l'activité annexe pour cet exercice.").'</div>';

		} else {

			$h .= \main\PdfUi::getFigures([
				[\util\TextUi::money($result['total']['products']), s("Produits")],
				[\util\TextUi::money($result['total']['charges']), s("Charges directes")],
				[\util\TextUi::money($result['total']['result']), s("Résultat")],
			]);

			$columns = $this->getColumns($result);

			$h .= '<table class="pdf-table-bordered">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th></th>';
						foreach($columns as $category => $amounts) {
							$h .= '<th class="text-end">'.$this->getColumnName($category).'</th>';
						}
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';
					foreach(self::getLines() as $key => [$name, $class]) {
						$h .= '<tr'.($class === '' ? '' : ' class="'.$class.' pdf-tr-title"').'>';
							$h .= '<td>'.$name.'</td>';
							foreach($columns as $category => $amounts) {
								$h .= '<td class="text-end">'.\util\TextUi::money($amounts[$key]).'</td>';
							}
						$h .= '</tr>';
					}
				$h .= '</tbody>';
			$h .= '</table>';

			$hasCategory = (count($result['categories']) > 1);

			$h .= '<table class="pdf-table-bordered">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Compte").'</th>';
						$h .= '<th>'.s("Libellé").'</th>';
						if($hasCategory) {
							$h .= '<th>'.s("Catégorie").'</th>';
						}
						$h .= '<th class="text-end">'.s("Montant").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';
					foreach(self::getGroups() as $side => $name) {
						$h .= '<tr class="tr-bold pdf-tr-title">';
							$h .= '<td colspan="'.($hasCategory ? 3 : 2).'">'.$name.'</td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($result['total'][$side]).'</td>';
						$h .= '</tr>';
						foreach($result[$side] as $account) {
							$h .= '<tr>';
								$h .= '<td>'.encode($account['class']).'</td>';
								$h .= '<td>'.encode($account['description']).($account['isCounted'] ? '' : '<br/><i>'.self::getNotCounted().'</i>').'</td>';
								if($hasCategory) {
									$h .= '<td>'.\journal\IncomeBookUi::getCategoryName($account['category']).'</td>';
								}
								$h .= '<td class="text-end">'.\util\TextUi::money($account['amount']).'</td>';
							$h .= '</tr>';
						}
						if($side === 'charges' and $result['hasAssets']) {
							$h .= '<tr>';
								$h .= '<td></td>';
								$h .= '<td>'.self::getAssetsLine().'</td>';
								if($hasCategory) {
									$h .= '<td></td>';
								}
								$h .= '<td class="text-end">'.\util\TextUi::money($result['assetsTotal']).'</td>';
							$h .= '</tr>';
						}
						if($side === 'charges' and $result['hasShares']) {
							$h .= '<tr>';
								$h .= '<td></td>';
								$h .= '<td>'.self::getSharesLine().'</td>';
								if($hasCategory) {
									$h .= '<td></td>';
								}
								$h .= '<td class="text-end">'.\util\TextUi::money($result['sharesTotal']).'</td>';
							$h .= '</tr>';
						}
					}
				$h .= '</tbody>';
			$h .= '</table>';

			if($result['hasAssets']) {

				$h .= '<table class="pdf-table-bordered">';
					$h .= '<thead>';
						$h .= '<tr>';
							$h .= '<th>'.s("Immobilisation").'</th>';
							if($hasCategory) {
								$h .= '<th>'.s("Catégorie").'</th>';
							}
							$h .= '<th class="text-end">'.s("Dotation").'</th>';
							$h .= '<th class="text-end">'.s("Part").'</th>';
							$h .= '<th class="text-end">'.s("Montant").'</th>';
						$h .= '</tr>';
					$h .= '</thead>';
					$h .= '<tbody>';
						foreach($result['assets'] as $asset) {
							$h .= '<tr>';
								$h .= '<td>'.encode($asset['asset']['description']).'</td>';
								if($hasCategory) {
									$h .= '<td>'.\journal\IncomeBookUi::getCategoryName($asset['category']).'</td>';
								}
								$h .= '<td class="text-end">'.\util\TextUi::money($asset['amortization']).'</td>';
								$h .= '<td class="text-end">'.self::getPercent($asset['partPercent']).'</td>';
								$h .= '<td class="text-end">'.\util\TextUi::money($asset['amount']).'</td>';
							$h .= '</tr>';
						}
						$h .= '<tr class="tr-bold pdf-tr-title">';
							$h .= '<td colspan="'.($hasCategory ? 4 : 3).'">'.s("Total").'</td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($result['assetsTotal']).'</td>';
						$h .= '</tr>';
					$h .= '</tbody>';
				$h .= '</table>';

			}

			if($result['hasShares']) {

				$h .= '<table class="pdf-table-bordered">';
					$h .= '<thead>';
						$h .= '<tr>';
							$h .= '<th>'.s("Compte").'</th>';
							$h .= '<th>'.s("Libellé").'</th>';
							if($hasCategory) {
								$h .= '<th>'.s("Catégorie").'</th>';
							}
							$h .= '<th class="text-end">'.s("Solde").'</th>';
							$h .= '<th class="text-end">'.s("Part").'</th>';
							$h .= '<th class="text-end">'.s("Montant").'</th>';
						$h .= '</tr>';
					$h .= '</thead>';
					$h .= '<tbody>';
						foreach($result['shares'] as $share) {
							$h .= '<tr>';
								$h .= '<td>'.encode($share['class']).'</td>';
								$h .= '<td>'.encode($share['description']).'</td>';
								if($hasCategory) {
									$h .= '<td>'.\journal\IncomeBookUi::getCategoryName($share['category']).'</td>';
								}
								$h .= '<td class="text-end">'.\util\TextUi::money($share['balance']).'</td>';
								$h .= '<td class="text-end">'.self::getPercent($share['partPercent']).'</td>';
								$h .= '<td class="text-end">'.\util\TextUi::money($share['amount']).'</td>';
							$h .= '</tr>';
						}
						$h .= '<tr class="tr-bold pdf-tr-title">';
							$h .= '<td colspan="'.($hasCategory ? 5 : 4).'">'.s("Total").'</td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($result['sharesTotal']).'</td>';
						$h .= '</tr>';
					$h .= '</tbody>';
				$h .= '</table>';

			}

			if($this->isDeficit($result)) {
				$h .= '<div class="pdf-note">'.self::getDeficit().'</div>';
			}

			foreach($this->getNotes($eStructure, $eFinancialYear, $result, FALSE) as $note) {
				$h .= '<div class="pdf-note">'.$note.'</div>';
			}

		}

		$h .= \journal\IncomeBookUi::getPdfFooter($eStructure);

		return $h;

	}

	/**
	 * Une colonne par catégorie, puis l'annexe entière sous la clé vide dès qu'il y a deux catégories.
	 *
	 * @return array<string, array{products: float, charges: float, result: float}>
	 */
	private function getColumns(array $result): array {

		$columns = $result['categories'];

		if(count($columns) > 1) {
			$columns[''] = $result['total'];
		}

		return $columns;

	}

	private function getColumnName(string $category): string {

		if($category === '') {
			return s("Activité annexe");
		}

		return \journal\IncomeBookUi::getCategoryName($category);

	}

	/** @return array<string, array{string, string}> chaque ligne de la synthèse, avec la classe de sa rangée */
	private static function getLines(): array {

		return [
			'products' => [s("Produits"), ''],
			'charges' => [s("Charges directes"), ''],
			'result' => [s("Résultat"), 'tr-bold'],
		];

	}

	private static function getGroups(): array {

		return [
			'products' => s("Produits"),
			'charges' => s("Charges directes"),
		];

	}

	private static function getAssetsLine(): string {
		return s("Part des dotations des immobilisations affectées");
	}

	private static function getSharesLine(): string {
		return s("Part des charges partagées");
	}

	private static function getNotCounted(): string {
		return s("compté par les immobilisations affectées");
	}

	private static function getPercent(float $partPercent): string {
		return \util\TextUi::pc($partPercent, 2);
	}

	private function isDeficit(array $result): bool {

		return (
			$result['kind'] === AncillaryResultLib::INDIVIDUAL and
			$result['total']['result'] < 0
		);

	}

	private static function getDeficit(): string {

		return s("Si l'activité annexe est rattachée au bénéfice agricole, ce déficit ne s'impute ni sur le bénéfice agricole ni sur le revenu global. L'exploitant peut renoncer au rattachement, avec une comptabilité et une déclaration propres à l'activité annexe.");

	}

	/**
	 * Les phrases de tête, dans l'ordre de la planche : ce que le résultat compte, l'absence de charge rangée,
	 * les dotations d'un exercice ouvert, la part privée que la clôture n'a pas encore sortie des charges
	 * partagées, la voie du sous-compte de 681 quand aucune fiche n'est affectée et
	 * qu'aucun sous-compte de 681 rangé ne porte de dotation (B5-P5), puis la règle de la forme. Le bouton de
	 * rangement n'a de sens qu'à l'écran.
	 */
	private function getNotes(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $result, bool $isScreen): array {

		$notes = [
			s("Ce résultat retient les comptes de produits et de charges de l'activité annexe, la part des dotations des immobilisations qui lui sont affectées et la part des charges partagées avec l'activité agricole. Les frais généraux en sont exclus."),
		];

		if($result['hasChargeClasses'] === FALSE and $result['hasAssets'] === FALSE) {

			$note = s("L'activité annexe n'a aucun compte de charges, et le résultat est donc égal aux produits.");

			if($isScreen and $eFinancialYear['canUpdateIncomeCategory']) {
				$note .= ' <a href="'.self::urlRange($eStructure, $eFinancialYear).'" class="btn btn-outline-primary btn-sm">'.s("Choisir les comptes").'</a>';
			}

			$notes[] = $note;

		}

		if($result['isProvisional']) {
			$notes[] = $result['hasAssets'] ?
				s("Sur un exercice ouvert, la part des dotations suit le plan d'amortissement des immobilisations.") :
				s("Sur un exercice ouvert, ce résultat ne compte que les dotations déjà enregistrées.");
		}

		if($result['isProvisional'] and $result['hasShares']) {
			$notes[] = s("Sur un exercice ouvert, la part privée d'une charge partagée n'en est retirée qu'à la clôture.");
		}

		if($result['hasAmortization'] === FALSE) {
			$notes[] = s("Passez la dotation d'une immobilisation propre à l'activité annexe sur un sous-compte de 681 de l'activité annexe.");
		}

		$notes[] = match($result['kind']) {
			AncillaryResultLib::INDIVIDUAL => s("Le rattachement de l'activité annexe au bénéfice agricole se choisit chaque année à la déclaration, et vaut pour toutes ses catégories ensemble."),
			AncillaryResultLib::COMPANY_MICRO => s("Ce résultat est une aide à la déclaration. La société déclare son activité annexe au réel, sur une 2031 pour les recettes commerciales ou une 2035 pour les non commerciales, et ne peut relever ni du micro-BIC ni du micro-BNC."),
			AncillaryResultLib::COMPANY_REAL => s("Le rattachement de l'activité annexe au bénéfice agricole se décide au niveau de la société, pour toutes ses catégories ensemble."),
		};

		return $notes;

	}

	public static function urlRange(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {

		return \structure\StructureUi::urlConnected('/account/', $eStructure).'&financialYear='.$eFinancialYear['id'];

	}

}
?>
