<?php
namespace financialYear;

class FecUi {

	public function getAttestation(\structure\Structure $eStructure): string {

		if(FinancialYearSetting::hasFecAttestation() === FALSE) {
			return '';
		}

		// Des littéraux du code, écrits tels quels comme le texte qui les entoure : ils ne viennent d'aucune saisie.
		$attestation = FinancialYearSetting::$fecAttestation;

		$libPdf = new \financialYear\PdfUi();

		$h = \main\PdfUi::getHeader();

		$h .= \main\PdfUi::getStructure(
			$eStructure,
			s("Attestation de conformité FEC"),
			$libPdf->getPeriod($eStructure, $eStructure['eFinancialYear'])
		);

		$h .= '<table class="pdf-table-bordered">';

			$h .= '<tbody>';
				$h .= '<tr>';
					$h .= '<td style="border: none; background-color: transparent;">';

						$h .= '<h3 class="mt-4">'.s("Texte de référence").'</h3>';
						$h .= '<p>'.s("Article A-47 A-1 du Livre des Procédures Fiscales, modifié par l'arrêté du 29 juillet 2013 sur le Contrôle Fiscal des Comptabilités Informatisées.").'</p>';

						$h .= '<p class="mt-3">'.s("Par la présente, {legalName} atteste que la structure du Fichier des Ecritures Comptables (FEC) qui est géré par le site {siteName}.org est conforme aux spécifications techniques de l'Administration Fiscale en application du texte cité en référence.", ['legalName' => $attestation['legalName']]).'</p>';

						$h .= '<p class="mt-3">'.s("La présente attestation est à produire auprès de l'Administration fiscale sur sa demande pour justifier de la conformité des logiciels utilisés pour l'entité :").'</p>';

						$h .= '<ul style="list-style-type: none;">';
							$h .= '<li>'.s("Raison sociale : {value}", encode($eStructure['legalName'] ?? $eStructure['name'])).'</li>';
							$h .= '<li>'.s("Adresse : {value}", $eStructure->getLegalAddress('html')).'</li>';
						$h .= '</ul>';

						$h .= '<p class="mt-3">'.s("Fait à {city}, le {value}", ['city' => $attestation['city'], 'value' => \util\DateUi::numeric(\Clock::date())]).'</p>';
						$h .= '<p>'.s("{signatory}, {quality} de {legalName}", ['signatory' => $attestation['signatory'], 'quality' => $attestation['quality'], 'legalName' => $attestation['legalName']]).'</p>';
					$h .= '</td>';
				$h .= '</tr>';
			$h .= '</tbody>';

		$h .= '</table>';


		$h .= \main\PdfUi::getFooter($eStructure, note: s("Attestation émise par {legalName}.", ['legalName' => $attestation['legalName']]));

		return $h;

	}

	/**
	 * Le panneau d'un exercice choisi dans la liste des documents, qui n'est pas toujours celui de la session.
	 */
	public function getView(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $data): \Panel {

		$h = '';

		if($eFinancialYear->isClosed() === FALSE) {

			$h .= \main\DesignUi::getCallout('info', s("L'exercice {value} n'étant pas encore clôturé, le FEC généré sera <b>provisoire</b> et ne peut être transmis à l'administration fiscale tel quel.", $eFinancialYear->getLabel()));


		}

		$h .= $this->nonComplianceCheck($eStructure, $eFinancialYear, $data);


		if($eFinancialYear->isClosed()) {
			$h .= '<div class="util-table-icon mb-1">'.\Asset::icon('info-circle').' '.s("Pensez à joindre une notice explicative à votre FEC.").'</div>';
		}

		$h .= '<div class="flex-buttons">';

			$h .= '<a class="btn btn-primary" data-ajax-download data-waiter href="'.\structure\StructureUi::urlConnected('/financialYear/fec:download').'&id='.$eFinancialYear['id'].'">';
				$h .= \Asset::icon('filetype-txt').' '.s("Format TXT");
			$h .= '</a>';

			$h .= '<a class="btn btn-outline-primary" data-ajax-download data-waiter href="'.\structure\StructureUi::urlConnected('/financialYear/fec:downloadCsv').'&id='.$eFinancialYear['id'].'">';
				$h .= \Asset::icon('filetype-csv').' '.s("Format CSV");
			$h .= '</a>';

		$h .= '</div>';

		return new \Panel(
			id: 'panel-fec-view',
			title: s("Générer votre fichier des écritures comptables"),
			body: $h,
			close: 'passthrough',
		);
	}

	private function hasNonCompliance(array $data): int {

		$nonCompliance = 0;

		if($data['hasSiren'] === FALSE) {
			$nonCompliance ++;
		}

		if($data['noJournal'] > 0) {
			$nonCompliance ++;
		}

		if($data['noDocument'] > 0) {
			$nonCompliance ++;
		}

		foreach($data['journalBalance'] as $balance) {
			if($balance[\journal\Operation::DEBIT] !== $balance[\journal\Operation::CREDIT]) {
				$nonCompliance ++;
			}
		}

		return $nonCompliance;

	}

	private function nonComplianceCheck(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $data): string {

		$nonCompliances = $this->hasNonCompliance($data);
		$h = '';

		if($nonCompliances === 0) {

			$h .= '<div class="util-block-success">'.s("Félicitations ! Aucune non-conformité à la génération d'un FEC n'a été détecté pour cet exercice").'</div>';

		} else {

			if($eFinancialYear->isClosed()) {

				$h .= \main\DesignUi::getCallout('warning', p("Attention, {value} non-conformité a été détectée.", "Attention, {value} non-conformités ont été détectées.", $nonCompliances).' '.s("Votre exercice comptable étant clôturé, vous ne pouvez cependant plus effectuer de correction et les erreurs se retrouveront dans le fichier téléchargé."));

			} else {

				$h .= \main\DesignUi::getCallout('warning', p("Attention, {value} non-conformité a été détectée. Corrigez-la dès que possible si l'écriture concernée permet une modification.", "Attention, {value} non-conformités ont été détectées. Corrigez-les dès que possible si les écritures concernées permettent une modification !", $nonCompliances));

			}

		}

		$h .= '<h3>'.("Points de vérification").'</h3>';

		$h .= '<table class="tr-hover tr-even">';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Critère").'</th>';
					$h .= '<th class="text-center td-min-content">'.s("Statut").'</th>';
					$h .= '<th>'.s("Détails").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';
				$h .= '<tr>';

					$h .= '<td>'.s("Présence du numéro SIREN").'</td>';
					$h .= '<td class="text-center td-min-content">';
					if($data['hasSiren']) {
						$h .= $this->getYes();
					} else {
						$h .= $this->getNo();
					}
					$h .= '</td>';
					$h .= '<td>';
						if($data['hasSiren'] === FALSE) {
							$h .= s("Non trouvé");
							$h .= '<br />';
							$h .= '<div class="util-annotation">'.s("Vous pouvez le configurer <link>sur cette page</link>", ['link' => '<a href="/structure/structure:update?id='.$eStructure['id'].'">']).'</div>';
						} else {
							$h .= s("Siren : {value}", encode(mb_substr($eStructure['siret'], 0, 9)));
						}
					$h .= '</td>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td>'.s("Journaux").'</td>';
					$h .= '<td class="text-center td-min-content">';
					if(($data['noJournal'] ?? 0) === 0) {
						$h .= $this->getYes();
					} else {
						$h .= $this->getNo();
					}
					$h .= '</td>';
					$h .= '<td>';
						if(($data['noJournal'] ?? 0) > 0) {
						 $h .= p("{value} écriture n'a pas de journal", "{value} écritures n'ont pas de journal", $data['noJournal']);
							$h .= '<div class="util-annotation">'.s("<link>Voir les écritures concernées</link>", ['link' => '<a href="'.\structure\StructureUi::urlJournal($eStructure).'/livre-journal?journalCode=-1">']).'</div>';
						}
					$h .= '</td>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td>'.s("Documents comptables").'</td>';
					$h .= '<td class="text-center td-min-content">';
					if($data['noDocument'] === 0) {
						$h .= $this->getYes();
					} else {
						$h .= $this->getNo();
					}
					$h .= '</td>';
					$h .= '<td>';
						if($data['noDocument'] > 0) {
							$h .= $eStructure->acceptProof()
								? p("{value} écriture n'a ni pièce comptable ni justificatif", "{value} écritures n'ont ni pièce comptable ni justificatif", $data['noDocument'])
								: p("{value} écriture n'a pas de document comptable", "{value} écritures n'ont pas de document comptable", $data['noDocument']);
							$h .= '<div class="util-annotation">'.s("<link>Voir les écritures concernées</link>", ['link' => '<a href="'.\structure\StructureUi::urlJournal($eStructure).'/livre-journal?hasDocument=0">']).'</div>';
						} else {
							$h .= $eStructure->acceptProof()
								? s("Toutes les écritures non validées ont une pièce comptable ou un justificatif.")
								: s("Toutes les écritures comptables ont une pièce comptable.");
						}
					$h .= '</td>';
				$h .= '</tr>';

				foreach($data['journalBalance'] as $journal) {

					if($journal['journalCode']->notEmpty()) {
						$eJournalCode = $data['cJournalCode'][$journal['journalCode']['id']];
					} else {
						$eJournalCode = new \journal\JournalCode();
					}

					$h .= '<tr>';
						$h .= '<td>';
							if($eJournalCode->empty()) {
								$h .= s("Équilibre des écritures sans journal");
							} else {
								$h .= s("Équilibre du journal \"{value}\"", encode($eJournalCode['name']));
							}
						$h .= '</td>';
						$h .= '<td class="text-center td-min-content">';
							if($journal[\journal\Operation::CREDIT] === $journal[\journal\Operation::DEBIT]) {
								$h .= $this->getYes();
							} else {
								$h .= $this->getNo();
							}
						$h .= '</td>';
						$h .= '<td>';
							if($journal[\journal\Operation::CREDIT] !== $journal[\journal\Operation::DEBIT]) {

								$amount = abs($journal[\journal\Operation::CREDIT] - $journal[\journal\Operation::DEBIT]);
								if($journal[\journal\Operation::DEBIT] > $journal[\journal\Operation::CREDIT]) {
									$direction = s("Solde débiteur");
								} else {
									$direction = s("Solde créditeur");
								}

								$h .= s("Déséquilibre de {amount} ({balance})", [
									'amount' => \util\TextUi::money($amount),
									'balance' => $direction,
								]);

								if($eJournalCode->empty()) {

									$h .= '<div class="util-annotation">'.s("<link>Voir les écritures sans journal</link>", ['link' => '<a href="'.\structure\StructureUi::urlJournal($eStructure).'/livre-journal?journalCode=-1">']).'</div>';

								} else {

									$h .= '<div class="util-annotation">'.s("<link>Voir les écritures du journal</link>", ['link' => '<a href="'.\structure\StructureUi::urlJournal($eStructure).'/livre-journal?journalCode='.$eJournalCode['id'].'">']).'</div>';

								}
							} else {

								if($eJournalCode->notEmpty()) {

									$h .= s("Ce journal est équilibré.");

 								} else {

									$h .= s("Les écritures sont équilibrées mais devraient se trouver dans des journaux.");

								}

							}
						$h .= '</td>';
					$h .= '</tr>';

				}
			$h .= '</thead>';
		$h .= '</table>';

		return $h;

	}

	private function getYes(): string {
		return '<span class="color-success">'.\Asset::icon('check-lg').'</span>';
	}
	private function getNo(): string {
		return '<span class="color-danger">'.\Asset::icon('x-lg').'</span>';
	}

}
?>
