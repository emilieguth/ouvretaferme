<?php
namespace company;

class ResetUi {

	public static function url(\structure\Structure $eStructure): string {
		return '/company/configuration:reset?id='.$eStructure['id'];
	}

	public function get(\structure\Structure $eStructure, array $summary): string {

		$eStructure->expects(['accountingResetRefusals']);

		if($eStructure->assertAccountingReset() === FALSE) {
			return $this->getRefusal($eStructure, $eStructure['accountingResetRefusals']);
		}

		$h = $this->getWeigh($summary);
		$h .= $this->getExports($eStructure, $summary['cFinancialYear']);
		$h .= $this->getForm($eStructure, $summary['configurationSet'], $summary['cRegisterEmptiable']);

		return $h;

	}

	/**
	 * Le refus est la page entière : rien à peser ni à décider. Les huit conditions se lisent toujours,
	 * pour qu'on sache ce qui ouvre le geste, puis le constat ne nomme que celles qui manquent.
	 */
	private function getRefusal(\structure\Structure $eStructure, array $refusals): string {

		$conditions = [
			s("Aucun exercice n'est clôturé"),
			s("Aucune écriture comptable n'a été validée"),
			s("Aucune déclaration de TVA n'est enregistrée déclarée"),
			s("Aucune liasse fiscale n'a été déposée"),
			s("Aucune déclaration des honoraires n'a été déposée"),
			s("Aucune demande d'aide à la reprise de votre comptabilité n'est en cours"),
			s("Aucun import de fichier FEC n'est en cours"),
			s("Aucun traitement automatique de votre comptabilité n'est en cours"),
		];

		$h = '<div class="util-block-info">';

			$h .= '<p>'.s("La réinitialisation de la comptabilité n'est possible que si les conditions suivantes sont réunies :").'</p>';

			$h .= '<ul>';
				foreach($conditions as $condition) {
					$h .= '<li>'.$condition.'</li>';
				}
			$h .= '</ul>';

			foreach($refusals as $refusal => $value) {

				$h .= '<p>'.match($refusal) {
					'cFinancialYear' => $this->getRefusalFinancialYears($eStructure, $value),
					'depositsOutside' => p("Une liasse fiscale a été déposée le {dates} pour un exercice qui n'existe plus.", "Des liasses fiscales ont été déposées les {dates}, et leur exercice n'existe plus.", count($value), ['dates' => $this->join(array_map(fn($date) => \util\DateUi::numeric($date), $value))]),
					'feesDeclared' => p("La déclaration des honoraires de {years} a été déposée.", "Les déclarations des honoraires de {years} ont été déposées.", count($value), ['years' => $this->join(array_map(strval(...), $value))]),
					'help' => match($value) {
						AccountingHelp::PROCESSING => s("Votre demande d'aide à la reprise de votre comptabilité est en cours de traitement par l'équipe de Ouvretaferme."),
						AccountingHelp::INCOMPLETE => s("Votre demande d'aide à la reprise de votre comptabilité attend votre réponse (<link>répondre</link>).", ['link' => '<a href="'.\structure\StructureUi::urlBase($eStructure).'/company/accountingHelp?reply=1">']),
					},
					'import' => s("Un import de fichier FEC est en cours (<link>voir</link>).", ['link' => '<a href="'.\structure\StructureUi::urlConnected('/financialYear/fec:import', $eStructure).'">']),
					'task' => s("Un traitement automatique de votre comptabilité est en cours, comme la lecture d'un relevé bancaire ou d'un justificatif. Réessayez dans quelques minutes."),
				}.'</p>';

			}

			$h .= '<p>'.s("Cette fonctionnalité n'est donc pas disponible pour votre structure.").'</p>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une seule phrase, une proposition par exercice : celle d'un exercice clôturé ou dont la liasse est
	 * déposée le nomme elle-même, les autres s'ouvrent sur « sur votre exercice ».
	 */
	private function getRefusalFinancialYears(\structure\Structure $eStructure, \Collection $cFinancialYear): string {

		$propositions = [];
		$yearsClosedOnly = [];

		foreach($cFinancialYear as $eFinancialYear) {

			$year = \financialYear\FinancialYearUi::getYear($eFinancialYear);
			$reasons = $eFinancialYear['resetRefusals'];
			$isClosed = array_key_exists('closed', $reasons);

			// Les exercices qui ne sont que clôturés se disent ensemble, en une proposition
			if($reasons === ['closed' => TRUE]) {
				$yearsClosedOnly[] = $year;
				continue;
			}

			$clauses = [];

			foreach($reasons as $reason => $value) {

				$clauses[] = match($reason) {
					'closed' => s("l'exercice {year} est clôturé", ['year' => $year]),
					'deposit' => $isClosed ? s("sa liasse fiscale a été déposée") : s("la liasse fiscale de votre exercice {year} a été déposée", ['year' => $year]),
					'operations' => p("{value} écriture comptable est validée (<link>voir</link>)", "{value} écritures comptables sont validées (<link>voir</link>)", $value, ['value' => \util\TextUi::number($value), 'link' => '<a href="'.\structure\StructureUi::urlFinancialYear($eFinancialYear, $eStructure).'/journal/livre-journal">']),
					'declarations' => p("{value} déclaration de TVA est enregistrée déclarée (<link>voir</link>)", "{value} déclarations de TVA sont enregistrées déclarées (<link>voir</link>)", $value, ['value' => \util\TextUi::number($value), 'link' => '<a href="'.\structure\StructureUi::urlConnected('/declaration-de-tva', $eStructure).'&financialYear='.$eFinancialYear['id'].'&tab=history">']),
					'transmissions' => p("{value} déclaration de TVA a été envoyée aux impôts (<link>voir</link>)", "{value} déclarations de TVA ont été envoyées aux impôts (<link>voir</link>)", $value, ['value' => \util\TextUi::number($value), 'link' => '<a href="'.\structure\StructureUi::urlConnected('/declaration-de-tva', $eStructure).'&financialYear='.$eFinancialYear['id'].'&tab=history">']),
					'taxReturns' => s("sa liasse fiscale a été envoyée aux impôts"),
				};

			}

			if($isClosed or array_key_exists('deposit', $reasons)) {
				$propositions[] = $this->join($clauses);
			} else {
				$propositions[] = s("sur votre exercice {year}, {reasons}", ['year' => $year, 'reasons' => $this->join($clauses)]);
			}

		}

		if($yearsClosedOnly !== []) {
			array_unshift($propositions, p("l'exercice {years} est clôturé", "les exercices {years} sont clôturés", count($yearsClosedOnly), ['years' => $this->join($yearsClosedOnly)]));
		}

		return ucfirst(implode(' ; ', $propositions)).'.';

	}

	/**
	 * Une structure qui n'a rien saisi ne perd que son exercice vide : la pesée le dit seul, sans les
	 * familles qui n'ont rien à effacer.
	 */
	private function getWeigh(array $summary): string {

		$intro = s("Vous repartirez du démarrage de la comptabilité, avec un nouvel exercice à créer.");

		if($summary['isEmpty']) {

			$consequences = [
				['icon' => 'journal-text', 'text' => $this->getFinancialYearsEmpty($summary)],
			];

			$rest = [
				s("Les ventes, les factures et les clients ne changent pas."),
				s("La comptabilité reste activée."),
			];

			return \main\DesignUi::getWeigh('danger', 'trash', NULL, $intro, $consequences, $rest, FALSE);

		}

		$consequences = [];

		// Une alerte se lit avant les autres conséquences
		if($summary['firstCashKept'] !== NULL) {
			$consequences[] = ['icon' => 'calendar-x', 'alert' => TRUE, 'text' => s("<b>Les opérations de caisse datées d'avant votre nouvel exercice</b>, dont la plus ancienne date du {value}, ne pourront pas passer en comptabilité.", \util\DateUi::numeric($summary['firstCashKept']))];
		}

		$consequences[] = ['icon' => 'journal-text', 'text' => $this->getFinancialYears($summary)];

		if($summary['nBankAccount'] > 0) {
			$consequences[] = ['icon' => 'bank', 'text' => $this->getBank($summary)];
		}

		if($summary['nCashKeptCashflow'] > 0) {
			$consequences[] = ['icon' => 'link-45deg', 'text' => p("<b>L'opération de caisse reliée à une opération bancaire</b> perdra ce lien.", "<b>Les {value} opérations de caisse reliées à une opération bancaire</b> perdront ce lien.", $summary['nCashKeptCashflow'], ['value' => \util\TextUi::number($summary['nCashKeptCashflow'])])];
		}

		if($summary['nProof'] > 0 or $summary['nAsset'] > 0 or $summary['nPdf'] > 0) {
			$consequences[] = ['icon' => 'paperclip', 'text' => $this->getDocuments($summary)];
		}

		if($summary['nImported'] > 0) {
			$consequences[] = ['icon' => 'arrow-repeat', 'text' => $this->getImported($summary)];
		}

		if($summary['nCashInactive'] > 0) {
			$consequences[] = ['icon' => 'calendar-x', 'alert' => TRUE, 'text' => p("<b>L'opération de caisse d'un cahier désactivé</b> déjà passée en comptabilité ne sera pas importée de nouveau.", "<b>Les {value} opérations de caisse des cahiers désactivés</b> déjà passées en comptabilité ne seront pas importées de nouveau.", $summary['nCashInactive'], ['value' => \util\TextUi::number($summary['nCashInactive'])])];
		}

		$rest = [
			s("Les ventes, les factures, les clients et les règlements ne changent pas."),
			s("Les factures électroniques reçues et envoyées ne changent pas."),
			s("Les numéros de compte du plan comptable choisis sur les fiches des produits, des clients, des tiers et du porte-monnaie ne changent pas, mais les numéros de compte personnalisés que vous aviez créés seront supprimés et retirés de ces fiches."),
			s("La comptabilité reste activée."),
		];

		if($summary['cRegisterKeptByValid']->notEmpty()) {
			array_unshift($rest, $this->getRegistersKept(
				$summary['cRegisterKeptByValid'],
				$summary['nCashKeptByValid'],
				p("car il y a une opération validée", "car il y a des opérations validées", $summary['nCashValidKeptByValid'])
			));
		}

		return \main\DesignUi::getWeigh('danger', 'trash', NULL, $intro, $consequences, $rest, FALSE);

	}

	private function getFinancialYearsEmpty(array $summary): string {

		$years = $this->getYears($summary['cFinancialYear']);

		return p(
			"<b>L'exercice {value}</b>, qui n'a aucune écriture, sera supprimé.",
			"<b>Les exercices {value}</b>, qui n'ont aucune écriture, seront supprimés.",
			$summary['nFinancialYear'],
			['value' => $this->join($years)]
		);

	}

	private function getFinancialYears(array $summary): string {

		$years = $this->getYears($summary['cFinancialYear']);
		$nFinancialYear = $summary['nFinancialYear'];
		$nOperation = $summary['nOperation'];

		$arguments = [
			'years' => $this->join($years),
			'value' => \util\TextUi::number($nOperation),
		];

		if($nFinancialYear === 1) {
			$subject = match($nOperation) {
				0 => s("<b>L'exercice {years}</b>, qui n'a aucune écriture,", $arguments),
				1 => s("<b>L'exercice {years} et son écriture</b>", $arguments),
				default => s("<b>L'exercice {years} et ses {value} écritures</b>", $arguments),
			};
		} else {
			$subject = match($nOperation) {
				0 => s("<b>Les exercices {years}</b>, qui n'ont aucune écriture,", $arguments),
				1 => s("<b>Les exercices {years} et leur écriture</b>", $arguments),
				default => s("<b>Les exercices {years} et leurs {value} écritures</b>", $arguments),
			};
		}

		$extras = [];

		if($summary['nPattern'] > 0) {
			$extras[] = p("la trame", "les {value} trames", $summary['nPattern'], ['value' => \util\TextUi::number($summary['nPattern'])]);
		}

		if($summary['nAccountCustom'] > 0) {
			$extras[] = s("les comptes ajoutés au plan comptable");
		}

		$single = ($nFinancialYear === 1 and $nOperation === 0);

		if($extras === []) {
			return $single ?
				s("{subject} sera supprimé.", ['subject' => $subject]) :
				s("{subject} seront supprimés.", ['subject' => $subject]);
		} else {
			return $single ?
				s("{subject} sera supprimé, avec {extras}.", ['subject' => $subject, 'extras' => $this->join($extras)]) :
				s("{subject} seront supprimés, avec {extras}.", ['subject' => $subject, 'extras' => $this->join($extras)]);
		}

	}

	private function getBank(array $summary): string {

		$nBankAccount = $summary['nBankAccount'];
		$nCashflow = $summary['nCashflow'];

		$arguments = ['value' => \util\TextUi::number($nCashflow)];

		$subject = match($nCashflow) {
			0 => p("<b>Le compte bancaire</b>", "<b>Les {accounts} comptes bancaires</b>", $nBankAccount, ['accounts' => $nBankAccount]),
			1 => p("<b>Le compte bancaire et son opération</b>", "<b>Les {accounts} comptes bancaires et leur opération</b>", $nBankAccount, ['accounts' => $nBankAccount]),
			default => p("<b>Le compte bancaire et ses {value} opérations</b>", "<b>Les {accounts} comptes bancaires et leurs {value} opérations</b>", $nBankAccount, $arguments + ['accounts' => $nBankAccount]),
		};

		return ($nBankAccount === 1 and $nCashflow === 0) ?
			s("{subject} sera supprimé.", ['subject' => $subject]) :
			s("{subject} seront supprimés.", ['subject' => $subject]);

	}

	/**
	 * Des cahiers gardés pour une même raison, nommés comme dans les paramètres de la caisse, avec toutes
	 * leurs opérations, validées ou en brouillon.
	 */
	private function getRegistersKept(\Collection $cRegister, int $nCash, string $reason): string {

		$arguments = [
			'registers' => $this->getRegistersName($cRegister),
			'value' => \util\TextUi::number($nCash),
			'reason' => $reason,
		];

		if($cRegister->count() === 1) {
			return p(
				"{registers} garde son opération et ne peut pas être réinitialisé, {reason}.",
				"{registers} garde ses {value} opérations et ne peut pas être réinitialisé, {reason}.",
				$nCash,
				$arguments
			);
		} else {
			return s("{registers} gardent leurs {value} opérations et ne peuvent pas être réinitialisés, {reason}.", $arguments);
		}

	}

	private function getRegistersName(\Collection $cRegister): string {
		return ucfirst($this->join(array_values($cRegister->makeArray(fn($eRegister) => s("le {value}", lcfirst(\cash\RegisterUi::getName($eRegister)))))));
	}

	private function getDocuments(array $summary): string {

		$documents = [];

		if($summary['nProof'] > 0) {
			$documents[] = p("le justificatif", "les {value} justificatifs", $summary['nProof'], ['value' => \util\TextUi::number($summary['nProof'])]);
		}

		if($summary['nAsset'] > 0) {
			$documents[] = p("l'immobilisation", "les {value} immobilisations", $summary['nAsset'], ['value' => \util\TextUi::number($summary['nAsset'])]);
		}

		if($summary['nPdf'] > 0) {
			$arguments = ['value' => \util\TextUi::number($summary['nPdf'])];

			// Le complément suit le nombre d'exercices, le nom celui des PDF
			if($summary['nFinancialYear'] === 1) {
				$documents[] = p("le PDF de l'exercice", "les {value} PDF de l'exercice", $summary['nPdf'], $arguments);
			} else {
				$documents[] = p("le PDF des exercices", "les {value} PDF des exercices", $summary['nPdf'], $arguments);
			}
		}

		$subject = $this->join($documents);

		// Le participe s'accorde au féminin quand les immobilisations sont seules à être effacées
		$isFeminine = ($summary['nProof'] === 0 and $summary['nPdf'] === 0);
		$isSingular = ($summary['nProof'] + $summary['nAsset'] + $summary['nPdf'] === 1);

		if($isFeminine) {

			if($isSingular) {
				return s("<b>{value}</b> sera supprimée.", ['value' => ucfirst($subject)]);
			} else {
				return s("<b>{value}</b> seront supprimées.", ['value' => ucfirst($subject)]);
			}

		} else {

			if($isSingular) {
				return s("<b>{value}</b> sera supprimé.", ['value' => ucfirst($subject)]);
			} else {
				return s("<b>{value}</b> seront supprimés.", ['value' => ucfirst($subject)]);
			}

		}

	}

	private function getImported(array $summary): string {

		$documents = [];

		if($summary['nPayment'] > 0) {
			$documents[] = p("le règlement", "les {value} règlements", $summary['nPayment'], ['value' => \util\TextUi::number($summary['nPayment'])]);
		}

		if($summary['nSale'] > 0) {
			$documents[] = p("la vente", "les {value} ventes", $summary['nSale'], ['value' => \util\TextUi::number($summary['nSale'])]);
		}

		if($summary['nInvoice'] > 0) {
			$documents[] = p("la facture", "les {value} factures", $summary['nInvoice'], ['value' => \util\TextUi::number($summary['nInvoice'])]);
		}

		if($summary['nCashImported'] > 0) {
			$documents[] = p("l'opération de caisse", "les {value} opérations de caisse", $summary['nCashImported'], ['value' => \util\TextUi::number($summary['nCashImported'])]);
		}

		$subject = ucfirst($this->join($documents));
		if($summary['nImported'] === 1) {
			return ($summary['nPayment'] === 1) ?
				s("<b>{value}</b> déjà passé en comptabilité sera de nouveau à importer.", ['value' => $subject]) :
				s("<b>{value}</b> déjà passée en comptabilité sera de nouveau à importer.", ['value' => $subject]);
		} else {
			return ($summary['nPayment'] > 0) ?
				s("<b>{value}</b> déjà passés en comptabilité seront de nouveau à importer.", ['value' => $subject]) :
				s("<b>{value}</b> déjà passées en comptabilité seront de nouveau à importer.", ['value' => $subject]);
		}

	}

	/**
	 * Les exports d'un exercice qui a des écritures, à télécharger avant le geste : le FEC n'existe pas
	 * au livre des recettes, que la partie double n'équilibre pas.
	 */
	private function getExports(\structure\Structure $eStructure, \Collection $cFinancialYear): string {

		$cFinancialYearExport = $cFinancialYear->find(fn($eFinancialYear) => $eFinancialYear['nOperation'] > 0);

		if($cFinancialYearExport->empty()) {
			return '';
		}

		$h = '<h3 class="mt-2">'.s("Exports").'</h3>';

		foreach($cFinancialYearExport as $eFinancialYear) {

			$h .= '<div class="util-deck mb-1">';

				$doors = '<div class="util-deck-doors">';

					if($eFinancialYear->isCashReceipts() === FALSE) {
						$doors .= '<a data-ajax-download data-waiter href="'.\structure\StructureUi::urlConnected('/financialYear/fec:download', $eStructure).'&id='.$eFinancialYear['id'].'" class="btn btn-sm btn-outline-primary">';
							$doors .= \Asset::icon('filetype-txt').' '.s("FEC");
						$doors .= '</a>';
					}

					$doors .= '<a data-ajax-download data-waiter href="/company/configuration:downloadArchive?id='.$eStructure['id'].'&financialYear='.$eFinancialYear['id'].'" class="btn btn-sm btn-outline-primary">';
						$doors .= \Asset::icon('archive').' '.s("Archive");
					$doors .= '</a>';

				$doors .= '</div>';

				$h .= \main\DesignUi::getDeckHead(
					'journal-text',
					'accounting',
					s("Exercice {value}", \financialYear\FinancialYearUi::getYear($eFinancialYear)),
					p("{value} écriture, du {from} au {to}", "{value} écritures, du {from} au {to}", $eFinancialYear['nOperation'], [
						'value' => \util\TextUi::number($eFinancialYear['nOperation']),
						'from' => \util\DateUi::numeric($eFinancialYear['startDate']),
						'to' => \util\DateUi::numeric($eFinancialYear['endDate']),
					]),
					after: $doors
				);

			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Les réglages se gardent par une question, qui ne nomme que ceux que la structure a faits et n'est pas
	 * posée quand elle n'en a fait aucun. Un cahier vidable se garde ou se vide, chacun par sa question. Son
	 * texte ne dit ce que la réponse change que s'il y a quelque chose à perdre : son solde initial et ses
	 * brouillons, la liaison à Stripe ou à SumUp, ou les comptes personnalisés qu'un cahier gardé devra
	 * retrouver dans le nouveau plan.
	 */
	private function getForm(\structure\Structure $eStructure, array $configurationSet, \Collection $cRegisterEmptiable): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/company/configuration:doReset', ['class' => 'form-columns form-columns-33 form-columns-xs mt-2']);

			$h .= $form->hidden('id', $eStructure);

			if($configurationSet !== []) {

				$settings = array_map(fn($setting) => match($setting) {
					'profileAccountNumber' => s("les numéros de compte par défaut, pour les produits qui n'ont pas le leur"),
					'reconciliation' => s("l'écart toléré au rapprochement bancaire"),
					'proofThresholds' => s("les seuils des justificatifs"),
					'ancillaryActivity' => s("l'activité annexe"),
				}, $configurationSet);

				$h .= $form->group(
					s("Garder les réglages de la comptabilité").\util\FormUi::info(ucfirst($this->join($settings)).'.'),
					$form->yesNo('keepConfiguration', TRUE)
				);

			}

			foreach($cRegisterEmptiable as $eRegister) {

				$label = s("Garder le {value}", lcfirst(\cash\RegisterUi::getName($eRegister))).$this->getRegisterAnswers($eRegister);

				$h .= $form->group($label, $form->yesNo('keepRegister['.$eRegister['id'].']', TRUE));

			}

			$h .= $form->group(
				content: $form->submit(s("Réinitialiser la comptabilité"), [
					'class' => 'btn btn-danger',
					'data-confirm' => s("La comptabilité de {value} sera réinitialisée. Continuer ?", $eStructure['name']),
					'data-waiter' => s("Réinitialisation en cours..."),
				])
			);

		$h .= $form->close();

		return $h;

	}

	/**
	 * Sous la question d'un cahier vidable, une phrase par réponse : ce qu'un « non » fait perdre, puis ce
	 * qu'un « oui » garde et laisse à faire. Rien quand la réponse ne change rien. Un cahier vidable ne porte
	 * que son solde initial et des brouillons (`ResetLib::getRegisters()`) : la réponse porte sur eux, sur le
	 * cahier, sa liaison et ses comptes. Le « oui » dit la date du plus ancien brouillon (`firstDraft`), comme
	 * l'alerte de la pesée pour un cahier gardé d'office : validé plus tard, un brouillon daté d'avant le nouvel
	 * exercice ne passera pas en comptabilité.
	 */
	private function getRegisterAnswers(\cash\Register $eRegister): string {

		$sentences = [];

		$lines = [];

		if($eRegister['nInitial'] > 0) {
			$lines[] = s("son solde initial");
		}

		if($eRegister['nDraft'] > 0) {
			$lines[] = p("l'opération non validée", "les {value} opérations non validées", $eRegister['nDraft'], ['value' => \util\TextUi::number($eRegister['nDraft'])]);
		}

		if($lines !== []) {

			$arguments = ['lines' => $this->join($lines)];

			if($eRegister->isStripeLinked()) {
				$sentences[] = s("Si vous ne gardez pas ce cahier, il sera supprimé avec {lines}, puis à recréer et à relier de nouveau à Stripe.", $arguments);
			} else if($eRegister->isSumupLinked()) {
				$sentences[] = s("Si vous ne gardez pas ce cahier, il sera supprimé avec {lines}, puis à recréer et à relier de nouveau à SumUp.", $arguments);
			} else {
				$sentences[] = s("Si vous ne gardez pas ce cahier, il sera supprimé avec {lines}, puis à recréer.", $arguments);
			}

		} else if($eRegister->isStripeLinked()) {
			$sentences[] = s("Si vous ne gardez pas ce cahier, il sera à relier de nouveau à Stripe.");
		} else if($eRegister->isSumupLinked()) {
			$sentences[] = s("Si vous ne gardez pas ce cahier, il sera à relier de nouveau à SumUp.");
		}

		$kept = [];

		if($eRegister['nInitial'] > 0) {
			$kept[] = s("son solde initial");
		}

		if($eRegister['nDraft'] > 0) {
			$kept[] = p(
				"l'opération non validée, qui date du {date} et ne pourra pas être importée en comptabilité si elle est datée d'avant votre nouvel exercice",
				"les {value} opérations non validées, dont la plus ancienne date du {date}, mais celles qui sont datées d'avant votre nouvel exercice ne pourront pas être importées en comptabilité",
				$eRegister['nDraft'],
				['value' => \util\TextUi::number($eRegister['nDraft']), 'date' => \util\DateUi::numeric($eRegister['firstDraft'])]
			);
		}

		if($kept !== []) {
			$sentences[] = s("Si vous le gardez, il conserve {kept}.", ['kept' => $this->join($kept)]);
		}

		return ($sentences === []) ? '' : \util\FormUi::info(implode(' ', $sentences));

	}

	public function getArchiveName(\financialYear\FinancialYear $eFinancialYear): string {
		return s("archive-{value}.zip", str_replace(' ', '', \financialYear\FinancialYearUi::getYear($eFinancialYear)));
	}

	private function getYears(\Collection $cFinancialYear): array {

		$years = $cFinancialYear->makeArray(fn($eFinancialYear) => \financialYear\FinancialYearUi::getYear($eFinancialYear));

		return array_reverse(array_values($years));

	}

	private function join(array $values): string {

		if(count($values) === 1) {
			return $values[0];
		}

		$last = array_pop($values);

		return s("{list} et {last}", ['list' => implode(', ', $values), 'last' => $last]);

	}

}
?>
