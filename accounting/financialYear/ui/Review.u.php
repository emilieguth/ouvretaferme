<?php
namespace financialYear;

class ReviewUi {

	public static function url(\structure\Structure $eStructure, FinancialYear $eFinancialYear): string {
		return \structure\StructureUi::urlConnected('/financialYear/review', $eStructure).'&id='.$eFinancialYear['id'];
	}

	/**
	 * Le retour vers la revue depuis un écran qu'une question a ouvert, le grand livre ou l'écran de
	 * clôture, qui en rouvre le panneau.
	 */
	public static function urlBack(\structure\Structure $eStructure, FinancialYear $eFinancialYear, string $questionKey): string {
		return self::url($eStructure, $eFinancialYear).'&question='.urlencode($questionKey);
	}

	public static function urlQuestion(\structure\Structure $eStructure, FinancialYear $eFinancialYear, string $questionKey): string {
		return \structure\StructureUi::urlConnected('/financialYear/review:question', $eStructure).'&id='.$eFinancialYear['id'].'&question='.urlencode($questionKey);
	}

	public static function getQuestionLabel(string $questionKey): string {

		return match($questionKey) {
			'A-ANALYSE-1' => s("Le dossier est analysé par l'écran de clôture"),
			'A-ATTENTE-1' => s("Les comptes d'attente 470 à 473 sont soldés"),
			'A-ATTENTE-2' => s("Les questions en suspens ont leur réponse"),
			'B-CAISSE-2' => s("Le comptage des espèces correspond au solde de caisse"),
			'B-CAISSE-1' => s("Le solde de caisse à la fin de l'exercice est vraisemblable"),
			'B-CCA-1' => s("Chaque associé confirme le solde de son compte courant"),
			'B-CCA-2' => s("Aucun compte courant d'associé ne passe débiteur pendant l'exercice"),
			'B-EMPRUNTS-1' => s("Le capital restant dû de chaque emprunt correspond à son tableau d'amortissement"),
			'B-EMPRUNTS-2' => s("Les intérêts d'emprunt correspondent aux tableaux d'amortissement"),
			'B-EMPRUNTS-3' => s("Les intérêts courus à la fin de l'exercice sont enregistrés"),
			'B-BANQUES-1' => s("Le solde de chaque compte bancaire correspond à son relevé"),
			'B-BANQUES-2' => s("Les virements internes sont soldés"),
			'B-BANQUES-4' => s("Chaque opération bancaire a son écriture"),
			'B-BANQUES-3' => s("Les frais et intérêts bancaires à payer ou à recevoir sont enregistrés"),
			'B-CAISSE-3' => s("Le solde de caisse n'est ni créditeur ni anormalement élevé"),
			'B-CAISSE-4' => s("Les remises d'espèces, de chèques et de cartes sont arrivées en banque"),
			'B-CAISSE-5' => s("La caisse enregistreuse a son certificat ou son attestation de conformité"),
			'B-CCA-3' => s("Les intérêts des comptes courants d'associés sont enregistrés s'il y a lieu"),
			'B-EMPRUNTS-4' => s("Les tableaux des emprunts sont classés au dossier"),
			'B-EMPRUNTS-5' => s("Les contrats d'emprunt et leurs garanties sont au dossier"),
			'B-BANQUES-5' => s("Les autorisations de découvert sont à jour"),
			'B-CCA-4' => s("La part déductible des intérêts des comptes courants d'associés est calculée"),
			'B-CCA-5' => s("Le contrat de prêt de chaque associé est déclaré"),
			'B-VMP-1' => s("Le solde de chaque placement correspond à son relevé"),
			'B-VMP-2' => s("Les placements sont évalués à la clôture, dépréciation et intérêts courus compris"),
			'B-VMP-5' => s("Les méthodes d'évaluation des placements sont rappelées en annexe"),
			'C-SOLDE-1' => s("Les soldes des comptes fournisseurs sont cohérents"),
			'C-SOLDE-2' => s("Aucune dette fournisseur ne reste due depuis plus de trois mois"),
			'C-SOLDE-3' => s("Les comptes fournisseurs débiteurs sont justifiés ou reclassés en 4091"),
			'C-SOLDE-4' => s("Les soldes fournisseurs importants à la clôture sont justifiés"),
			'C-SOLDE-5' => s("Les dettes envers les fournisseurs d'immobilisations sont au compte 404"),
			'C-FNP-1' => s("Les factures non parvenues et les avoirs à recevoir sont enregistrés"),
			'C-CHARGES-1' => s("Les achats sont imputés aux bons comptes, fournisseur par fournisseur"),
			'C-CHARGES-2' => s("Les factures d'achat importantes sont contrôlées par sondage"),
			'C-CHARGES-3' => s("Aucune facture d'immobilisation n'est passée en charges"),
			'C-CHARGES-5' => s("Chaque charge est rattachée à son exercice"),
			'C-CHARGES-4' => s("Les conventions entre la société et ses dirigeants ou associés sont relevées"),
			'D-606-1' => s("Les charges d'eau, d'énergie, de carburant, de maintenance et de télécommunications ont tous leurs mois"),
			'D-LOC-1' => s("Les loyers et les redevances de crédit-bail correspondent aux contrats"),
			'D-LOC-2' => s("Le matériel racheté en fin de crédit-bail est inscrit en immobilisation"),
			'D-LOC-3' => s("Les loyers, redevances et charges locatives mensuels ont tous leurs mois"),
			'D-VEH-1' => s("Les frais de véhicules correspondent aux véhicules de l'entreprise"),
			'D-TVAVEH-1' => s("La TVA du carburant n'est déduite que dans sa part déductible"),
			'D-ISVEH-1' => s("La part des loyers de véhicules au-delà du plafond est réintégrée"),
			'D-ASS-1' => s("Chaque contrat d'assurance a toutes ses échéances"),
			'D-ASS-2' => s("Les assurances de l'entreprise et celles de l'exploitant ou des associés sont sur leurs comptes"),
			'D-CAD-1' => s("La TVA n'est déduite ni sur les cadeaux de plus de 73 €, ni sur l'hébergement des dirigeants et du personnel"),
			'D-2067-1' => s("Les cadeaux et les frais de réception sont relevés au-delà de leur seuil"),
			'D-HON-3' => s("Les honoraires au-delà de {value} par bénéficiaire sont déclarés", \util\TextUi::money(\fees\FeesSetting::THRESHOLD, precision: 0)),
			'D-FORM-1' => s("Les remboursements de formation à recevoir sont enregistrés"),
			'D-REVUE-1' => s("Les charges externes qui ont beaucoup changé depuis l'exercice précédent sont expliquées"),
			'D-LOC-4' => s("Les contrats de location et de crédit-bail sont classés au dossier"),
			'D-VEH-2' => s("Les indemnités kilométriques remboursées sont justifiées"),
			'D-VEH-3' => s("Les cartes grises sont classées au dossier"),
			'D-ASS-4' => s("Les contrats d'assurance sont classés au dossier"),
			'D-CAD-2' => s("Les tickets de restaurant portent le nom des convives"),
			'D-HON-1' => s("Aucune facture d'honoraires ne révèle de litige"),
			'E-SOLDE-1' => s("Les soldes des comptes clients sont cohérents"),
			'E-SOLDE-2' => s("Aucune créance client ne reste due depuis plus de trois mois"),
			'E-SOLDE-3' => s("Les comptes clients créditeurs sont justifiés ou reclassés en 4191"),
			'E-SOLDE-4' => s("Les soldes clients importants à la clôture sont justifiés"),
			'E-FAE-1' => s("Les factures à établir et les avoirs à émettre sont enregistrés"),
			'E-DOUTEUX-1' => s("Les créances douteuses sont isolées et dépréciées"),
			'E-CA-1' => s("Le chiffre d'affaires correspond aux ventes et aux factures enregistrées"),
			'E-CA-2' => s("Les factures de vente sont numérotées sans rupture"),
			'E-CA-3' => s("Les factures de vente importantes sont contrôlées par sondage"),
			'E-CA-4' => s("L'évolution du chiffre d'affaires par activité est expliquée"),
			'E-CA-5' => s("Le taux de marge est cohérent avec la profession et les exercices précédents"),
			'F-STOCK-1' => s("Les stocks de fin d'exercice sont comptés et enregistrés"),
			'F-STOCK-3' => s("La valorisation du stock est vérifiée sur quelques articles"),
			'F-STOCK-4' => s("Le stock qui a perdu de sa valeur est déprécié"),
			'F-STOCK-2' => s("Le suivi de stock tenu hors du logiciel est contrôlé"),
			'G-ACQ-1' => s("Les acquisitions de l'exercice ont chacune leur fiche d'immobilisation"),
			'G-PROD-1' => s("Les productions immobilisées de l'exercice sont enregistrées"),
			'G-PROD-2' => s("Les immobilisations en cours mises en service pendant l'exercice sont passées en immobilisation"),
			'G-INV-2' => s("Les biens mis au rebut sont sortis du registre"),
			'G-CES-1' => s("Les cessions d'immobilisation sont enregistrées et rattachées à leur fiche"),
			'G-CES-2' => s("La plus-value de cession est imposée selon le bon régime"),
			'G-ORI-1' => s("Le registre des immobilisations concorde avec la comptabilité"),
			'G-ORI-2' => s("Les durées d'amortissement correspondent à l'usage des biens"),
			'G-ORI-3' => s("Les amortissements des véhicules de tourisme au-delà du plafond sont réintégrés"),
			'G-FIL-1' => s("Les titres de participation valent au moins leur valeur au bilan"),
			'G-DG-1' => s("Les dépôts de garantie versés ou rendus pendant l'exercice sont enregistrés"),
			'G-DG-2' => s("Les dépôts de garantie au bilan correspondent à leurs justificatifs"),
			'H-TNS-1' => s("La rémunération du travail des associés suit les décisions de l'assemblée"),
			'H-TNS-3' => s("Les indemnités journalières perçues par l'exploitant sont reportées à la liasse"),
			'H-SOC-1' => s("Les cotisations sociales de l'exploitant correspondent à l'avis de la MSA"),
			'H-SOC-2' => s("L'écart avec l'avis de la MSA est régularisé"),
			'H-MAD-1' => s("Les cotisations facultatives de l'exploitant (loi Madelin) correspondent aux attestations des assureurs"),
			'H-MAD-3' => s("La part des cotisations facultatives au-delà du plafond déductible est réintégrée"),
			'H-SAL-3' => s("Les salaires bruts et les charges sociales des salariés correspondent au récapitulatif annuel de paie"),
			'H-SAL-4' => s("Les salaires restant à verser et les avances aux salariés au dernier jour sont justifiés"),
			'H-SAL-5' => s("Les congés payés acquis et non pris sont provisionnés"),
			'H-SAL-8' => s("Les charges sociales rapportées aux salaires sont cohérentes avec l'exercice précédent"),
			'H-SAL-9' => s("Les soldes dus aux caisses sociales sont justifiés"),
			'H-SAL-12' => s("Les aides à l'embauche perçues ou à recevoir sont enregistrées"),
			'H-SAL-10' => s("Les taxes et contributions assises sur les salaires sont dues et payées"),
			'H-SAL-11' => s("Les avantages aux salariés restent dans leurs plafonds d'exonération"),
			'I-TVA-REG-1' => s("Le régime de TVA de l'exercice est le bon"),
			'I-TVA-COL-1' => s("Les taux de TVA sont ceux de la réglementation"),
			'I-TVA-COL-2' => s("La TVA déclarée correspond à la comptabilité"),
			'I-TVA-DED-1' => s("La TVA déductible est cohérente avec les achats de l'exercice"),
			'I-TVA-SOLDE-1' => s("Les soldes de TVA au dernier jour sont justifiés"),
			'I-TAX-1' => s("Les impôts et taxes correspondent à leurs avis"),
			'I-TAX-2' => s("Les impôts et taxes sont cohérents avec l'exercice précédent"),
			'I-RI-1' => s("Les crédits d'impôt auxquels la structure a droit sont demandés"),
			'I-RES-2' => s("Les réintégrations et déductions extracomptables sont reportées à la liasse"),
			'I-IS-1' => s("Les conditions du taux réduit d'impôt sur les sociétés sont remplies"),
			'I-TVA-COL-3' => s("Les opérations intracommunautaires et autoliquidées sont déclarées"),
			'J-EI-1' => s("Les apports et prélèvements de l'exploitant sont justifiés"),
			'J-EI-2' => s("Le compte de l'exploitant rejoint le capital"),
			'J-EI-3' => s("Les frais financiers sont réintégrés quand le compte de l'exploitant est débiteur"),
			'J-SOC-1' => s("Le capital souscrit et sa libération sont bien enregistrés"),
			'J-SOC-2' => s("L'affectation du résultat correspond au procès-verbal"),
			'J-SOC-3' => s("La réserve légale est dotée"),
			'J-KP-1' => s("Les capitaux propres restent au moins égaux à la moitié du capital"),
			'J-DIV-1' => s("Les dividendes distribués ont leurs déclarations"),
			'J-SUB-1' => s("Les subventions de l'exercice et leur quote-part au résultat sont justes"),
			'J-PR-1' => s("Les provisions réglementées sont justifiées"),
			'J-PRC-1' => s("Les litiges en cours sont provisionnés"),
			'K-46-1' => s("Les soldes des comptes de débiteurs et créditeurs divers sont justifiés"),
			'K-CCA-1' => s("Les charges et produits constatés d'avance ont leur justificatif"),
			'K-RES-1' => s("Les autres charges et produits sont à leur place"),
			'K-RES-2' => s("Les autres charges et produits ont la bonne TVA"),
			'K-RES-3' => s("Les écritures sur un compte exceptionnel supprimé depuis 2025 sont relues"),
		};

	}

	public static function getCycleLabel(string $cycle): string {

		return match($cycle) {
			ReviewLib::CYCLE_FORMAL => s("Régularité formelle"),
			ReviewLib::CYCLE_TREASURY => s("Trésorerie et financement"),
			ReviewLib::CYCLE_PURCHASE => s("Achats et fournisseurs"),
			ReviewLib::CYCLE_EXTERNAL => s("Charges externes"),
			ReviewLib::CYCLE_SALE => s("Ventes et clients"),
			ReviewLib::CYCLE_STOCK => s("Stocks"),
			ReviewLib::CYCLE_ASSET => s("Immobilisations"),
			ReviewLib::CYCLE_STAFF => s("Personnel"),
			ReviewLib::CYCLE_TAX => s("Impôts et taxes"),
			ReviewLib::CYCLE_CAPITAL => s("Capitaux et provisions"),
			ReviewLib::CYCLE_OTHER => s("Autres comptes"),
		};

	}

	public function getTitle(\structure\Structure $eStructure, FinancialYear $eFinancialYear): string {

		// L'écran de clôture demande le droit de gérer la comptabilité : qui ne l'a pas revient aux
		// états financiers de l'exercice.
		$back = $eStructure->canManageAccounting()
			? \structure\StructureUi::urlConnected('/financialYear/:close', $eStructure).'&id='.$eFinancialYear['id']
			: \structure\StructureUi::urlOverview($eStructure, eFinancialYear: $eFinancialYear);

		return \main\DesignUi::getPageHeader(
			s("Revue manuelle"),
			context: s("Exercice {value}", FinancialYearUi::getYear($eFinancialYear)),
			back: $back
		);

	}

	/**
	 * Le bouton de l'écran de clôture qui mène à la revue.
	 */
	public static function getEntry(\structure\Structure $eStructure, FinancialYear $eFinancialYear): string {

		return '<a href="'.self::url($eStructure, $eFinancialYear).'" class="btn btn-outline-secondary">'.\Asset::icon('list-check').' '.s("Revue manuelle").'</a>';

	}

	/**
	 * La revue entière : l'avancement, puis un bloc par cycle. Le geste qui ouvre le panneau d'une
	 * question, rouvert au retour du grand livre, se pose quand la page en désigne une.
	 */
	public function display(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $cycles, array $states, array $summary, bool $isClosed, ?string $questionOpened): string {

		$h = $this->getProgress($summary, $isClosed);

		foreach($cycles as $cycle) {
			$h .= $this->getCycle($eStructure, $eFinancialYear, $cycle, $states);
		}

		if($questionOpened !== NULL) {
			$h .= '<div '.attr('onrender', 'history.removeArgument("question"); new Ajax.Navigation(this).url("'.self::urlQuestion($eStructure, $eFinancialYear, $questionOpened).'").fetch()').'></div>';
		}

		return $h;

	}

	public function getProgress(array $summary, bool $isClosed): string {

		$verified = $summary['software'] + $summary['manual'];

		$parts = $isClosed
			? [
				'success' => [$summary['manual'], p("{value} vérifiée manuellement", "{value} vérifiées manuellement", $summary['manual'])],
			]
			: [
				'success' => [$verified, p("{value} vérifiée, dont {software} par Ouvretaferme et {manual} manuellement", "{value} vérifiées, dont {software} par Ouvretaferme et {manual} manuellement", $verified, ['software' => $summary['software'], 'manual' => $summary['manual']])],
				'danger' => [$summary['blocking'], p("{value} bloque la clôture", "{value} bloquent la clôture", $summary['blocking'])],
				'warning' => [$summary['watch'], p("{value} à regarder", "{value} à regarder", $summary['watch'])],
			];

		// Une légende n'entre qu'avec l'état qu'elle nomme, et une barre sans part ne dit rien. Le
		// conteneur reste, vide : c'est lui que la réponse d'un enregistrement remplace.
		$parts = array_filter($parts, fn(array $part) => $part[0] > 0);

		if($parts === []) {
			return '<div id="review-progress"></div>';
		}

		$h = '<div id="review-progress" class="mb-2">';

			$h .= \main\DesignUi::getProgress(array_map(fn(string $color) => [$parts[$color][0], $color], array_keys($parts)), $summary['total']);

			$entries = [];
			foreach($parts as $color => [, $label]) {
				$entries[] = \main\DesignUi::getLegendItem($label, \main\DesignUi::getLegendMark('bg-'.$color));
			}
			$h .= \main\DesignUi::getLegend($entries, class: 'mt-1');

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un cycle : sa tête, qui dit où il en est, et le tableau de ses questions. Les questions hors du
	 * logiciel se replient sous le tableau, elles ne se tranchent qu'à la main.
	 */
	public function getCycle(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $cycle, array $states): string {

		$layers = min(count($cycle['inside']) + count($cycle['outside']) - 1, 3);

		$alerts = '';

		if($cycle['blocking'] > 0) {
			$alerts .= '<span class="color-danger">'.\Asset::icon('exclamation-triangle').'</span> '.p("{value} bloquante", "{value} bloquantes", $cycle['blocking']).' ';
		}

		if($cycle['watch'] > 0) {
			$alerts .= '<span class="color-warning">'.\Asset::icon('exclamation-triangle').'</span> '.p("{value} à regarder", "{value} à regarder", $cycle['watch']);
		}

		$h = '<div id="review-cycle-'.$cycle['cycle'].'" class="util-deck '.($layers > 0 ? 'util-deck-'.$layers : '').' '.($cycle['isOpen'] ? 'util-deck-open' : '').' mb-1">';

			$h .= \main\DesignUi::getDeckHeadVisual(
				'',
				self::getCycleLabel($cycle['cycle']),
				($cycle['verified'] === 0)
					? p("{value} question", "{value} questions", $cycle['total'])
					: p("{value} vérifiée sur {total}", "{value} vérifiées sur {total}", $cycle['verified'], ['total' => $cycle['total']]),
				aside: $alerts,
				toggle: \main\DesignUi::getDeckToggle()
			);

			$h .= '<div class="util-deck-fold">';

				$h .= $this->getQuestions($eStructure, $eFinancialYear, $cycle['inside'], $states);

				if($cycle['outside'] !== []) {

					$h .= '<div class="util-deck-slot'.($cycle['isOutsideOpen'] ? ' util-deck-open' : '').'">';

						// Le nom d'une ligne et non util-deck-title, qui ferait un second titre de cycle.
						$h .= \main\DesignUi::getDeckHeadVisual('', NULL, more: '<span class="util-deck-row-name">'.p("{value} question hors du logiciel", "{value} questions hors du logiciel", count($cycle['outside'])).'</span>', toggle: \main\DesignUi::getDeckToggle('util-deck-slot'));

						$h .= '<div class="util-deck-fold">';
							$h .= $this->getQuestions($eStructure, $eFinancialYear, $cycle['outside'], $states);
						$h .= '</div>';

					$h .= '</div>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	private function getQuestions(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $questionKeys, array $states): string {

		$h = '';

		foreach($questionKeys as $questionKey) {

			$state = $states[$questionKey];

			$h .= '<a href="'.self::urlQuestion($eStructure, $eFinancialYear, $questionKey).'" class="util-deck-row">';

				$h .= '<span class="util-deck-row-name">';
					$h .= self::getQuestionLabel($questionKey);
					if(in_array($state['state'], [ReviewLib::STATE_BLOCKING, ReviewLib::STATE_WATCH], TRUE)) {
						// Une question lue dans les justificatifs n'a pas de point de clôture : elle dit ce qui
						// manque à ses justificatifs.
						$annotation = ($state['reading'] === NULL)
							? encode(FinancialYearUi::getCheckTitle($state['check'], $eFinancialYear))
							: self::getReadingAnnotation($questionKey, $state['reading']);
						$h .= ' <span class="util-annotation">'.$annotation.'</span>';
					}
				$h .= '</span>';

				$h .= '<span class="text-end">'.self::getVerification($state).'</span>';
				$h .= '<span class="util-deck-arrow">'.\Asset::icon('chevron-right').'</span>';

			$h .= '</a>';

		}

		return $h;

	}

	/**
	 * Le geste qui rend conforme une question lue dans les justificatifs.
	 */
	private static function getReadingAnnotation(string $questionKey, array $reading): string {

		return match($questionKey) {
			'D-VEH-3' => p("Joindre un justificatif à {value} véhicule", "Joindre un justificatif à {value} véhicules", $reading['missing']),
			'D-ASS-4' => s("Déposer un contrat dans le dossier Assurance"),
		};

	}

	public static function getVerification(array $state): string {

		return match($state['state']) {
			ReviewLib::STATE_SOFTWARE => '<span class="color-success">'.\Asset::icon('check-lg').'</span> '.s("Ouvretaferme"),
			ReviewLib::STATE_MANUAL => '<span class="color-success">'.\Asset::icon('person-check').'</span> '.s("Manuel").'<br/><span class="font-sm">'.self::getAuthor($state['eReview']).'</span>',
			ReviewLib::STATE_WATCH => '<span class="color-warning">'.\Asset::icon('exclamation-triangle').'</span> '.s("À regarder"),
			ReviewLib::STATE_BLOCKING => '<span class="color-danger">'.\Asset::icon('exclamation-triangle').'</span> '.s("Bloquant"),
			ReviewLib::STATE_TODO => s("À vérifier"),
			ReviewLib::STATE_UNREVIEWED => s("Non revue"),
		};

	}

	private static function getAuthor(Review $eReview): string {

		return s("{user}, {date}", [
			'user' => \user\UserUi::name($eReview['updatedBy']),
			'date' => \util\DateUi::numeric($eReview['updatedAt'], \util\DateUi::DATE),
		]);

	}

	/**
	 * Le panneau d'une question : les points de l'écran de clôture qu'elle lit et les comptes qu'elle
	 * regarde, en lignes comme la liste de la revue, l'extrait du grand livre pour un compte seul,
	 * puis la vérification, en formulaire pour qui peut l'écrire.
	 */
	public function getQuestion(\structure\Structure $eStructure, FinancialYear $eFinancialYear, string $questionKey, array $question, array $state, array $accounts, array $book, bool $isWritable, bool $loansLink = FALSE, array $loansAccrued = []): \Panel {

		$h = '';

		if($question['scope'] === ReviewLib::SCOPE_SOFTWARE) {
			$h .= '<p>'.match($questionKey) {
				'A-ANALYSE-1' => s("L'écran de clôture analyse l'exercice chaque fois qu'il s'ouvre."),
				'J-EI-2' => s("La clôture vire le compte de l'exploitant au capital, et l'ouverture y porte le résultat."),
				'J-EI-3' => s("La liasse calcule la réintégration des frais financiers à la ligne FP de la 2139."),
			}.'</p>';
		}

		// Les points d'abord, puis les comptes, dans un seul bloc
		$rows = '';

		if($question['scope'] === ReviewLib::SCOPE_CLOSING and $state['state'] !== ReviewLib::STATE_UNREVIEWED) {
			$rows .= $this->getPoints($eStructure, $eFinancialYear, $questionKey, $question, $state);
		}

		if($question['scope'] === ReviewLib::SCOPE_PROOF and $state['reading'] !== NULL) {
			$rows .= match($question['reading']) {
				'transportProof' => $this->getVehicles($eStructure, $state['reading']['cAsset']),
				'insuranceProof' => $this->getInsurance($eStructure, $state['reading']),
			};
		}

		if($loansLink) {
			$rows .= self::getRow(s("Voir vos emprunts"), '', \loan\LoanUi::urlList($eStructure));
		}

		if($loansAccrued !== []) {
			$rows .= $this->getLoansAccrued($eStructure, $eFinancialYear, $loansAccrued);
		}

		if($question['accounts'] !== []) {
			$rows .= $this->getAccounts($eStructure, $eFinancialYear, $questionKey, $question, $accounts, $state['charts']);
		}

		if(in_array('fees', $question['checks'], TRUE) and $question['scope'] === ReviewLib::SCOPE_CLOSING and $state['state'] !== ReviewLib::STATE_UNREVIEWED) {
			$rows .= $this->getFeesElsewhere($eStructure, $eFinancialYear, $state);
		}

		if($rows !== '') {
			$h .= \main\DesignUi::getDeckFold($rows, 'mb-1');
		}

		if($book !== []) {
			$h .= '<h3 class="mt-2">'.s("Écritures du compte {value}", encode($book['account'])).'</h3>';
			$h .= new \journal\BookUi()->getExtract($eStructure, $eFinancialYear, $book);
		}

		$h .= '<h3 class="'.($h === '' ? '' : 'mt-2').'">'.s("Vérification").'</h3>';

		$h .= $isWritable
			? $this->getForm($eStructure, $eFinancialYear, $state)
			: $this->getPresentation($state);

		return new \Panel(
			id: 'panel-review-question',
			title: self::getQuestionLabel($questionKey),
			subTitle: self::getCycleLabel($question['cycle']),
			body: $h,
		);

	}

	/**
	 * Une ligne du bloc : celle qui mène ailleurs porte son chevron, et sa cible n'est donnée qu'à qui
	 * peut s'en servir. Un compte de charge régulière y ajoute ses barres du mois, avant le chevron.
	 */
	private static function getRow(string $name, string $aside, ?string $url, string $class = '', string $bars = ''): string {

		$content = '<span class="util-deck-row-name">'.$name.'</span>';
		$content .= '<span class="text-end">'.$aside.'</span>';
		$content .= $bars;

		return ($url === NULL)
			? '<div class="util-deck-row '.$class.'">'.$content.'</div>'
			: '<a href="'.$url.'" class="util-deck-row '.$class.'">'.$content.'<span class="util-deck-arrow">'.\Asset::icon('chevron-right').'</span></a>';

	}

	/**
	 * Une absence, en ligne sans lien.
	 */
	private static function getRowEmpty(string $text): string {
		return '<div class="util-deck-row"><span class="util-deck-row-name"><span class="util-empty">'.$text.'</span></span></div>';
	}

	/**
	 * Les points de l'écran de clôture que la question lit, une ligne chacun, qui mène au point. Sur le
	 * fond de l'état, l'icône garde la couleur du texte. Un point absent qui n'a rien relevé dit ce
	 * qu'il a cherché, sans lien : il n'y a pas de point à ouvrir.
	 */
	private function getPoints(\structure\Structure $eStructure, FinancialYear $eFinancialYear, string $questionKey, array $question, array $state): string {

		$year = FinancialYearUi::getYear($eFinancialYear);

		if($state['isNothingFound']) {

			$title = match($question['checks'][0]) {
				'assetSupplier' => s("Aucun achat d'immobilisation chez un fournisseur courant en {value}", $year),
				'overdueThirdParty' => self::getOverdueTitle($question, $state, $year),
				'placement' => s("Aucun placement en {value}", $year),
				'periodicCharge' => s("Aucune charge régulière des comptes {accounts} n'a de mois sans écriture en {year}", ['accounts' => self::getAccountsList($question['accounts']), 'year' => $year]),
				'vatFuel' => s("Aucun carburant n'a sa TVA déduite en entier en {value}", $year),
				'fees' => s("Aucun bénéficiaire d'honoraires, de commissions ou de frais d'actes au-delà de {threshold} en {year}", ['threshold' => \util\TextUi::money(\fees\FeesSetting::THRESHOLD, precision: 0), 'year' => $year]),
				'previousVariation' => s("Aucune charge des comptes {accounts} n'a beaucoup changé depuis {year}", ['accounts' => self::getAccountsList($question['accounts']), 'year' => FinancialYearUi::getYear($state['eFinancialYearPrevious'])]),
				'disposalProduct' => s("Aucun produit de cession aux comptes {accounts} ni fiche vendue en {year}", ['accounts' => self::getAccountsList([\account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS, \account\AccountSetting::PRODUCT_FINANCIAL_ASSET_VALUE_CLASS]), 'year' => $year]),
				'deposit' => s("Aucun dépôt de garantie en {value}", $year),
				'grantBrut' => s("Aucune subvention d'investissement en {value}", $year),
				'otherResult' => s("Aucune autre charge ni autre produit à relire en {value}", $year),
				'exceptionalResult' => s("Aucune écriture sur un compte exceptionnel supprimé en {value}", $year),
			};

			return self::getRow($title, \Asset::icon('check-lg').' '.s("Ouvretaferme"), NULL, 'util-deck-row-state util-deck-accent-success');

		}

		if($state['checks'] === []) {
			return self::getRowEmpty(s("L'écran de clôture ne présente pas ce point en {value}.", $year));
		}

		$h = '';

		foreach($state['checks'] as $check) {

			if($question['debtor']) {
				$title = $check['hasDebtor']
					? s("Un compte courant d'associé passe débiteur en cours d'exercice")
					: s("Aucun compte courant d'associé ne passe débiteur pendant l'exercice");
			} else if($check['key'] === 'abnormalBalance' and $question['side'] === ReviewLib::SIDE_SUPPLIER) {
				if($check['suppliers'] > 0) {
					$title = p("Un compte fournisseur est débiteur", "{value} comptes fournisseurs sont débiteurs", $check['suppliers']);
				} else if($check['frozenSuppliers'] > 0) {
					$title = p("Un compte fournisseur débiteur n'a pas bougé depuis deux exercices", "{value} comptes fournisseurs débiteurs n'ont pas bougé depuis deux exercices", $check['frozenSuppliers']);
				} else {
					$title = s("Aucun compte fournisseur n'est débiteur");
				}
			} else if($check['key'] === 'abnormalBalance' and $question['side'] === ReviewLib::SIDE_CUSTOMER) {
				if($check['customers'] > 0) {
					$title = p("Un compte client est créditeur", "{value} comptes clients sont créditeurs", $check['customers']);
				} else if($check['frozenCustomers'] > 0) {
					$title = p("Un compte client créditeur n'a pas bougé depuis deux exercices", "{value} comptes clients créditeurs n'ont pas bougé depuis deux exercices", $check['frozenCustomers']);
				} else {
					$title = s("Aucun compte client n'est créditeur");
				}
			} else if($check['isSideClear']) {
				$title = match($check['key']) {
					'overdueThirdParty' => self::getOverdueTitle($question, $state, $year),
					'accrual' => match($question['side']) {
						ReviewLib::SIDE_CHARGE => s("Les factures non parvenues de {value} sont constatées", $year),
						ReviewLib::SIDE_PRODUCT => s("Les factures à établir de {value} sont constatées", $year),
					},
				};
			} else {
				$title = encode(FinancialYearUi::getCheckTitle($check, $eFinancialYear));
			}

			[$accent, $label] = match($check['reviewState']) {
				ReviewLib::STATE_BLOCKING => ['danger', \Asset::icon('exclamation-triangle').' '.s("Bloquant")],
				ReviewLib::STATE_WATCH => ['warning', \Asset::icon('exclamation-triangle').' '.s("À regarder")],
				ReviewLib::STATE_TODO => ['todo', s("À vérifier")],
				ReviewLib::STATE_SOFTWARE => ['success', \Asset::icon('check-lg').' '.s("Ouvretaferme")],
			};

			$url = $eStructure->canManageAccounting()
				? self::getCheckUrl($eStructure, $eFinancialYear, $questionKey, $check)
				: NULL;

			$h .= self::getRow($title, $label, $url, 'util-deck-row-state util-deck-accent-'.$accent);

		}

		if($state['complement'] !== NULL) {
			$h .= $this->getComplement($eStructure, $eFinancialYear, $questionKey, $state);
		}

		return $h;

	}

	/**
	 * La ligne de ce que la question demande en plus de ses points, sous eux : faite, elle rend la
	 * question conforme avec eux ; à faire, ou hors de ce que le logiciel peut constater, elle la laisse
	 * à vérifier, et elle n'a de lien que s'il y a un endroit où la faire.
	 */
	private function getComplement(\structure\Structure $eStructure, FinancialYear $eFinancialYear, string $questionKey, array $state): string {

		$year = FinancialYearUi::getYear($eFinancialYear);
		$isDone = $state['complement']['isDone'];

		[$title, $url] = match($state['complement']['key']) {
			'inventoryFile' => [
				$isDone
					? s("Feuille de comptage jointe à l'inventaire de {value}", $year)
					: s("Joindre la feuille de comptage de l'inventaire de {value}", $year),
				self::getInventoryFileUrl($eStructure, $eFinancialYear, $questionKey, array_column($state['checks'], NULL, 'key')['stock']),
			],
			'disposalVat' => [
				s("Vérifier la TVA des cessions d'immobilisation de {value}", $year),
				NULL,
			],
		};

		[$accent, $label] = $isDone
			? ['success', \Asset::icon('check-lg').' '.s("Ouvretaferme")]
			: ['todo', s("À vérifier")];

		return self::getRow($title, $label, $eStructure->canManageAccounting() ? $url : NULL, 'util-deck-row-state util-deck-accent-'.$accent);

	}

	/**
	 * L'écran d'inventaire, où la feuille se joint, n'ouvre qu'une fois l'exercice terminé, et le point
	 * stock ne donne son adresse qu'à ce moment-là : avant, la ligne mène où mène celle du point.
	 */
	private static function getInventoryFileUrl(\structure\Structure $eStructure, FinancialYear $eFinancialYear, string $questionKey, array $check): string {

		return ($check['url'] !== NULL)
			? $check['url']
			: self::getCheckUrl($eStructure, $eFinancialYear, $questionKey, $check);

	}

	/**
	 * La ligne d'un point mène à son onglet de l'écran de clôture, où la question revient en tête.
	 */
	private static function getCheckUrl(\structure\Structure $eStructure, FinancialYear $eFinancialYear, string $questionKey, array $check): string {
		return \structure\StructureUi::urlConnected('/financialYear/:close', $eStructure).'&id='.$eFinancialYear['id'].'&tab='.$check['phase'].'&question='.urlencode($questionKey);
	}

	/**
	 * La ligne d'un retard que la question n'a pas trouvé de son côté, que le point soit absent ou
	 * qu'il ne relève que l'autre côté : les deux disent la même chose.
	 */
	private static function getOverdueTitle(array $question, array $state, string $year): string {

		return match($question['side']) {
			ReviewLib::SIDE_SUPPLIER => s("Aucune dette fournisseur due depuis plus de {days} jours en {year}", ['days' => $state['overdueDays'], 'year' => $year]),
			ReviewLib::SIDE_CUSTOMER => s("Aucune créance client due depuis plus de {days} jours en {year}", ['days' => $state['overdueDays'], 'year' => $year]),
		};

	}

	/**
	 * Les comptes d'une question, énumérés comme dans une phrase. La ligne d'un point et celle des
	 * comptes sans écriture se lisent l'une sous l'autre dans le même panneau, et nomment les mêmes comptes.
	 */
	private static function getAccountsList(array $accounts): string {

		$last = array_pop($accounts);

		return ($accounts === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $accounts), 'last' => $last]);

	}

	/**
	 * Les mois sans écriture d'un compte, énumérés comme les comptes.
	 */
	private static function getMonthsList(array $months): string {
		return self::getAccountsList(array_map(fn(string $month) => \util\DateUi::getMonthName((int)substr($month, 5, 2)), $months));
	}

	/**
	 * Les véhicules à l'actif, une ligne chacun vers les justificatifs de sa fiche, avec leur nombre.
	 */
	private function getVehicles(\structure\Structure $eStructure, \Collection $cAsset): string {

		$h = '';

		foreach($cAsset as $eAsset) {

			// Une fiche reprise sans sa date d'acquisition reste à l'actif.
			$annotation = ($eAsset['acquisitionDate'] === NULL)
				? encode($eAsset['accountLabel'])
				: s("{account}, acquis le {date}", [
					'account' => encode($eAsset['accountLabel']),
					'date' => \util\DateUi::numeric($eAsset['acquisitionDate'], \util\DateUi::DATE),
				]);

			$name = encode($eAsset['description']).' <span class="util-annotation">'.$annotation.'</span>';

			// Un fichier effacé ne compte pas, mais la ligne dit comme l'onglet de la fiche qu'il est là.
			if($eAsset['proofs'] > 0) {
				[$accent, $label] = ['success', \Asset::icon('check-lg').' '.p("{value} justificatif", "{value} justificatifs", $eAsset['proofs'])];
			} else if($eAsset['proofsErased'] > 0) {
				[$accent, $label] = ['warning', \Asset::icon('exclamation-triangle').' '.s("Justificatif non conservé")];
			} else {
				[$accent, $label] = ['warning', \Asset::icon('exclamation-triangle').' '.s("Aucun justificatif")];
			}

			$url = $eStructure->canManageAccounting()
				? \structure\StructureUi::urlConnected('/immobilisation/'.$eAsset['id'], $eStructure).'&tab='.\asset\AssetUi::TAB_PROOF
				: NULL;

			$h .= self::getRow($name, $label, $url, 'util-deck-row-state util-deck-accent-'.$accent);

		}

		return $h;

	}

	/**
	 * Les intérêts courus à la clôture selon les échéanciers, dits une fois en tête, puis une ligne par emprunt en
	 * cours vers sa fiche, et leur total en pied, celui qui se confronte au 1688.
	 */
	private function getLoansAccrued(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $loansAccrued): string {

		$h = self::getRow('<b>'.p("Intérêts courus au {date} selon l'échéancier", "Intérêts courus au {date} selon les échéanciers", $loansAccrued['cLoan']->count(), ['date' => \util\DateUi::numeric($eFinancialYear['endDate'])]).'</b>', '', NULL);

		foreach($loansAccrued['cLoan'] as $eLoan) {
			$h .= self::getRow(encode($eLoan['name']), \util\TextUi::money($eLoan['accruedInterest']), \loan\LoanUi::url($eLoan, $eStructure));
		}

		// Le pied n'a pas de lien : son chevron, masqué, garde le total sous la colonne des montants des emprunts
		$h .= '<div class="util-deck-row">';
			$h .= '<span class="util-deck-row-name"><b>'.s("Total").'</b></span>';
			$h .= '<span class="text-end"><b>'.\util\TextUi::money($loansAccrued['total']).'</b></span>';
			$h .= '<span class="util-deck-arrow not-visible">'.\Asset::icon('chevron-right').'</span>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le dossier Assurance des justificatifs, en une ligne qui y mène.
	 */
	private function getInsurance(\structure\Structure $eStructure, array $reading): string {

		if($reading['proofs'] > 0) {
			[$accent, $title, $label] = ['success', p("Le dossier Assurance compte {value} justificatif", "Le dossier Assurance compte {value} justificatifs", $reading['proofs']), \Asset::icon('check-lg').' '.s("Ouvretaferme")];
		} else if($reading['proofsErased'] > 0) {
			[$accent, $title, $label] = ['warning', p("Justificatif non conservé dans le dossier Assurance", "Justificatifs non conservés dans le dossier Assurance", $reading['proofsErased']), \Asset::icon('exclamation-triangle').' '.s("À regarder")];
		} else {
			[$accent, $title, $label] = ['warning', s("Aucun justificatif dans le dossier Assurance"), \Asset::icon('exclamation-triangle').' '.s("À regarder")];
		}

		$url = $eStructure->canManageAccounting()
			? \structure\StructureUi::urlProofs($eStructure).'?'.http_build_query(['tab' => \proof\Proof::INSURANCE])
			: NULL;

		return self::getRow($title, $label, $url, 'util-deck-row-state util-deck-accent-'.$accent);

	}

	/**
	 * Les comptes que la question regarde, une ligne chacun vers son grand livre, qui ramène ici, et pour
	 * une charge régulière ses barres du mois, que $charts porte par numéro de compte.
	 */
	private function getAccounts(\structure\Structure $eStructure, FinancialYear $eFinancialYear, string $questionKey, array $question, array $accounts, array $charts): string {

		if($accounts === []) {
			return self::getRowEmpty(p("Aucune écriture sur le compte {list} en {year}.", "Aucune écriture sur les comptes {list} en {year}.", count($question['accounts']), ['list' => self::getAccountsList($question['accounts']), 'year' => FinancialYearUi::getYear($eFinancialYear)]));
		}

		$h = '';

		foreach($accounts as $accountLabel => $account) {

			$balance = round($account['debit'] - $account['credit'], 2);

			if($balance > 0) {
				$side = ' '.s("débiteur");
			} else if($balance < 0) {
				$side = ' '.s("créditeur");
			} else {
				$side = '';
			}

			$name = encode((string)$accountLabel);
			// La balance ne nomme pas un compte absent du plan de l'exercice
			if($account['accountLabel'] !== NULL) {
				$name .= ' '.encode($account['accountLabel']);
			}
			// Un compte du panneau sans barres : hors d'une question de charges régulières, ou porté par
			// son seul à-nouveau, que les totaux du mois ne comptent pas
			$chart = $charts[(string)$accountLabel] ?? NULL;

			$annotation = p("{value}&nbsp;écriture", "{value}&nbsp;écritures", $account['count']);

			if($question['coverage']) {
				$annotation = ($account['nonJustified'] === 0.0)
					? p("{value}&nbsp;écriture, justifiée", "{value}&nbsp;écritures, toutes justifiées", $account['count'])
					: s("{count}, {amount} non justifiés ({share}&nbsp;%)", [
						'count' => $annotation,
						'amount' => \util\TextUi::money($account['nonJustified']),
						'share' => \util\TextUi::number($account['share'], 1),
					]);
			} else if($chart !== NULL and $chart['missing'] !== []) {
				$annotation = s("{count}, aucune en {months}", ['count' => $annotation, 'months' => self::getMonthsList($chart['missing'])]);
			}

			$name .= ' <span class="util-annotation">'.$annotation.'</span>';

			$url = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/grand-livre?accountLabel='.urlencode((string)$accountLabel).'&question='.urlencode($questionKey);

			$h .= self::getRow($name, \util\TextUi::money(abs($balance)).$side, $url, bars: ($chart === NULL) ? '' : FinancialYearUi::getPeriodicBars($chart));

		}

		return $h;

	}

	/**
	 * Les écritures sans tiers du point des honoraires qu'un autre exercice porte, une ligne par compte vers le grand
	 * livre de cet exercice : les comptes au-dessus ne lisent que l'exercice revu. Une facture restée due à la clôture
	 * d'un exercice à l'engagement est dans l'exercice d'avant.
	 */
	private function getFeesElsewhere(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $state): string {

		$h = '';

		foreach($state['checks'] as $check) {

			if($check['key'] !== 'fees') {
				continue;
			}

			foreach($check['years'] as $fees) {

				foreach($fees['withoutThirdParty']['financialYears'] ?? [] as $financialYear) {

					$eFinancialYearOperation = $financialYear['eFinancialYear'];

					if($eFinancialYearOperation->is($eFinancialYear)) {
						continue;
					}

					foreach($financialYear['accounts'] as $accountPrefix => $operations) {

						$name = p("{value} écriture sans tiers sur le compte {account} en {year}", "{value} écritures sans tiers sur le compte {account} en {year}", $operations, ['account' => $accountPrefix, 'year' => FinancialYearUi::getYear($eFinancialYearOperation)]);

						if($eFinancialYearOperation->acceptAdd() === FALSE) {
							$name .= ' <span class="util-annotation">'.s("exercice clos").'</span>';
						} else if(array_any($financialYear['operationsUpdatable'], fn(bool $updatable) => $updatable) === FALSE) {
							$name .= ' <span class="util-annotation">'.p("non modifiable", "non modifiables", $operations).'</span>';
						}

						$h .= self::getRow($name, '', \structure\StructureUi::urlJournal($eStructure, $eFinancialYearOperation).'/grand-livre?accountLabel='.urlencode((string)$accountPrefix));

					}

				}

			}

		}

		return $h;

	}

	/**
	 * Qui a vérifié la question et quand.
	 */
	private static function getVerifier(array $state): ?string {

		return match($state['state']) {
			ReviewLib::STATE_SOFTWARE => s("Ouvretaferme"),
			ReviewLib::STATE_MANUAL => s("{user}, le {date}", [
				'user' => \user\UserUi::name($state['eReview']['updatedBy']),
				'date' => \util\DateUi::numeric($state['eReview']['updatedAt'], \util\DateUi::DATE),
			]),
			ReviewLib::STATE_BLOCKING, ReviewLib::STATE_WATCH, ReviewLib::STATE_TODO, ReviewLib::STATE_UNREVIEWED => NULL,
		};

	}

	/**
	 * La vérification en lecture seule : qui l'a faite et sa remarque.
	 */
	private function getPresentation(array $state): string {

		$h = '';

		$verifier = self::getVerifier($state);

		if($verifier !== NULL) {
			$h .= '<dt>'.s("Vérifiée par").'</dt><dd>'.$verifier.'</dd>';
		}

		if($state['eReview']->notEmpty() and $state['eReview']['comment'] !== NULL) {
			$h .= '<dt>'.s("Remarque").'</dt><dd>'.\util\TextUi::multiline($state['eReview']['comment']).'</dd>';
		}

		if($h === '') {
			return '<p class="color-muted">'.s("Personne n'a encore vérifié cette question.").'</p>';
		}

		return '<dl class="util-presentation util-presentation-1">'.$h.'</dl>';

	}

	/**
	 * La vérification en une seule grille : qui l'a faite en premier rang, puis la réponse et la
	 * remarque.
	 */
	private function getForm(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $state): string {

		$eReview = $state['eReview'];
		$verifier = self::getVerifier($state);

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/financialYear/review:doUpdate', $eStructure), ['id' => 'review-question-form', 'class' => 'form-columns form-columns-33 form-columns-xs', 'autocomplete' => 'off']);

			$h .= $form->hidden('id', $eFinancialYear);
			$h .= $form->hidden('questionKey', $eReview['questionKey']);

			if($verifier !== NULL) {
				$h .= $form->group(s("Vérifiée par"), $verifier);
			}

			$h .= $form->dynamicGroups($eReview, ['verified', 'comment']);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Review::model()->describer($property, [
			'verified' => s("Question vérifiée"),
			'comment' => s("Remarque"),
		]);

		switch($property) {

			case 'verified':
				$d->field = 'yesNo';
				break;

		}

		return $d;

	}

}
?>
