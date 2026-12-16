<?php
namespace vat;

Class AlertUi {
	public static function getError(string $fqn): mixed {

		return match($fqn) {

			'Declaration::refundAmount.check', 'Declaration::refundRequested.check' => s("Le montant ne peut pas être négatif"),
			'Declaration::refundAmount.empty' => s("Indiquez le montant demandé"),
			'Declaration::refundAmount.tooHigh' => fn(Declaration $e) => s("Maximum {value}, le crédit remboursable", \util\TextUi::money($e->getRefundMaximum(), precision: 0)),
			'Declaration::refundAmount.tooLow' => function(Declaration $e) {

				$values = [
					'excess' => \util\TextUi::money($e->getRefundExcess(), precision: 0),
					'lowest' => \util\TextUi::money($e->getRefundLowest(), precision: 0),
					'minimum' => \util\TextUi::money($e->getRefundMinimum(), precision: 0),
				];

				if($e->getRefundExcess() === 0.0) {
					return s("Minimum {minimum}, sauf en cas de cession, cessation, décès ou entrée dans un groupe TVA", $values);
				} else if($e->hasRefundableCredit()) {
					return s("Au plus {excess}, l'excédent de versement, ou au moins {lowest}, le crédit ne se remboursant qu'à partir de {minimum} sauf en cas de cession, cessation, décès ou entrée dans un groupe TVA", $values);
				} else {
					return s("Maximum {excess}, l'excédent de versement, le crédit ne se remboursant qu'à partir de {minimum} sauf en cas de cession, cessation, décès ou entrée dans un groupe TVA", $values);
				}

			},
			'Declaration::refundRequested.tooHigh' => fn(Declaration $e) => s("Maximum {value}", \util\TextUi::money($e->getRefundMaximum(), precision: 0)),
			'Declaration::refundRequested.tooLow' => function(Declaration $e) {

				if($e->getRefundExcess() === 0.0) {
					return s("Minimum {value}", \util\TextUi::money($e->getRefundMinimum(), precision: 0));
				} else if($e->hasRefundableCredit()) {
					return s("Au plus {excess} ou au moins {lowest}", ['excess' => \util\TextUi::money($e->getRefundExcess(), precision: 0), 'lowest' => \util\TextUi::money($e->getRefundLowest(), precision: 0)]);
				} else {
					return s("Maximum {value}", \util\TextUi::money($e->getRefundExcess(), precision: 0));
				}

			},
			'Declaration::refundApplicant.empty' => s("Indiquez le nom du demandeur"),
			'Declaration::refundQuality.empty' => s("Indiquez sa qualité"),
			'Declaration::refundReceived.check', 'Declaration::refundReceived.empty' => s("Indiquez si le remboursement est arrivé"),
			'Declaration::refundMethod.check', 'Declaration::refundMethod.empty' => s("Choisissez le versement ou l'imputation"),
			'Declaration::refundBankAccount.check', 'Declaration::refundBankAccount.empty' => s("Choisissez le compte à créditer"),
			'Declaration::refundEvent.check' => s("Choisissez une situation proposée"),
			'Declaration::refundEventDate.check', 'Declaration::refundEventDate.empty' => s("Indiquez la date"),

			'Declaration::edi.siret' => s("Le SIRET de votre structure est absent ou invalide. Corrigez-le dans les réglages de la structure avant d'envoyer la déclaration aux impôts."),
			'Declaration::edi.closed' => s("L'envoi aux impôts n'est pas encore ouvert sur {siteName}. Déposez cette déclaration dans votre espace professionnel."),
			'Declaration::edi.mandateSiren' => s("Le mandat donné à {siteName} ne porte pas le SIREN de l'entreprise qui a tenu cette période, et {siteName} ne peut pas envoyer la déclaration en son nom. Déposez-la dans votre espace professionnel."),
			'Declaration::edi.empty' => s("La déclaration n'a encore aucune donnée. Enregistrez-la avant de l'envoyer aux impôts."),
			'Declaration::edi.accountingChanged' => s("Vos écritures ont changé depuis votre dernier enregistrement de la déclaration. Vérifiez le formulaire, puis enregistrez-le de nouveau avant de l'envoyer aux impôts."),
			'Declaration::edi.version' => s("{siteName} ne sait pas encore envoyer ce formulaire aux impôts. Déposez cette déclaration dans votre espace professionnel."),
			'Declaration::edi.periodLength' => s("Un exercice de plus de douze mois se déclare en deux fois. Déposez cette déclaration dans votre espace professionnel."),
			'Declaration::edi.periodOpen' => s("La déclaration ne peut être envoyée qu'après la fin de sa période."),
			'Declaration::edi.campaignOpen' => fn(string $opens) => s("L'envoi aux impôts sera ouvert le {date}.", ['date' => \util\DateUi::textual(substr($opens, 0, 10), \util\DateUi::DATE)]),
			'Declaration::edi.campaign' => s("{siteName} ne peut pas envoyer aux impôts une déclaration établie sur un formulaire d'une année antérieure. Déposez-la dans votre espace professionnel."),
			'Declaration::edi.excise' => s("Seule l'accise sur le gazole non routier agricole peut être envoyée aux impôts par {siteName}. Pour un crédit ou une autre taxe d'accise, déposez cette déclaration dans votre espace professionnel."),
			'Declaration::edi.total' => fn(int $maximum) => s("Le total à payer dépasse {value}, ce que l'envoi aux impôts n'accepte pas. Déposez cette déclaration dans votre espace professionnel.", \util\TextUi::money($maximum, precision: 0)),
			'Declaration::edi.coherence' => fn(array $lines) => p("Une base est déclarée sans sa taxe, ou une taxe sans sa base, sur la ligne {lines}. Corrigez la déclaration avant de l'envoyer aux impôts.", "Une base est déclarée sans sa taxe, ou une taxe sans sa base, sur les lignes {lines}. Corrigez la déclaration avant de l'envoyer aux impôts.", count($lines), ['lines' => implode(', ', $lines)]),
			'Declaration::edi.rounding' => fn(array $lines) => p("La taxe de la ligne {lines}, arrondie à l'euro, vaut 0 €, et les impôts refusent une base déclarée sans taxe.", "Les taxes des lignes {lines}, arrondies à l'euro, valent 0 €, et les impôts refusent une base déclarée sans taxe.", count($lines), ['lines' => implode(', ', $lines)]),
			'Declaration::edi.ratio' => fn(array $lines) => p("La taxe de la ligne {lines} ne correspond pas au taux de sa base. Corrigez la déclaration avant de l'envoyer aux impôts.", "La taxe des lignes {lines} ne correspond pas au taux de leur base. Corrigez la déclaration avant de l'envoyer aux impôts.", count($lines), ['lines' => implode(', ', $lines)]),
			'Declaration::edi.required' => fn(array $lines) => p("La ligne {lines} est servie sans les lignes qui doivent l'accompagner. Corrigez la déclaration avant de l'envoyer aux impôts.", "Les lignes {lines} sont servies sans les lignes qui doivent les accompagner. Corrigez la déclaration avant de l'envoyer aux impôts.", count($lines), ['lines' => implode(', ', $lines)]),
			'Declaration::edi.atMost' => fn(array $lines) => p("Le montant de la ligne {lines} est inférieur à la somme de ce qu'il comprend. Corrigez la déclaration avant de l'envoyer aux impôts.", "Le montant des lignes {lines} est inférieur à la somme de ce qu'il comprend. Corrigez la déclaration avant de l'envoyer aux impôts.", count($lines), ['lines' => implode(', ', $lines)]),
			'Declaration::edi.a1' => fn(array $natures, float $rate) => ($natures === [])
				? s("Le montant des ventes et prestations de la ligne A1 est négatif, et la déclaration ne peut pas partir ainsi. Vérifiez les avoirs et les écritures de la période avant de l'envoyer aux impôts.")
				: implode(' ', array_map(fn(string $nature) => match($nature) {
					'disposal' => s("Une cession d'immobilisation est enregistrée en TVA collectée à {rate} %, un taux qui n'a pas de ligne sur la déclaration.", ['rate' => \util\TextUi::number($rate)]),
					'in-kind' => s("Un apport ou un retrait d'immobilisation est enregistré en TVA collectée à {rate} %, un taux qui n'a pas de ligne sur la déclaration.", ['rate' => \util\TextUi::number($rate)]),
					'intracom' => s("Une acquisition intracommunautaire est enregistrée en TVA collectée à {rate} %, un taux qui n'a pas de ligne sur la déclaration.", ['rate' => \util\TextUi::number($rate)]),
				}, $natures)).' '.s("Corrigez l'écriture dans le journal avant d'envoyer la déclaration aux impôts."),
			'Declaration::edi.negative' => fn(array $places, int $fields) => p("Un montant négatif figure {places}, ce que les impôts refusent sur toute déclaration de TVA. Corrigez la déclaration avant de l'envoyer aux impôts.", "Des montants négatifs figurent {places}, ce que les impôts refusent sur toute déclaration de TVA. Corrigez la déclaration avant de l'envoyer aux impôts.", $fields, ['places' => DeclarationUi::getPlaces($places)]),
			'Declaration::edi.equal' => fn(array $lines, array $linesCompared) => s("Le total déclaré en {lines} ne correspond pas à celui déclaré en {compared}. Corrigez la déclaration avant de l'envoyer aux impôts.", ['lines' => implode(', ', $lines), 'compared' => implode(', ', $linesCompared)]),
			'Declaration::edi.percent' => fn(string $line, float $maximum) => s("Le pourcentage de la ligne {line} doit être positif et ne pas dépasser {maximum}. Corrigez la déclaration avant de l'envoyer aux impôts.", ['line' => $line, 'maximum' => \util\TextUi::number($maximum)]),
			'Declaration::edi.annex' => s("Le total des taxes assimilées de la ligne 29 est servi sans le détail de l'annexe 3310-A. Corrigez la déclaration avant de l'envoyer aux impôts."),
			'Declaration::edi.annexAlone' => s("L'annexe 3310-A est servie alors que la déclaration ne porte aucun montant. Corrigez la déclaration avant de l'envoyer aux impôts."),
			'Declaration::edi.unsupported' => fn(array $lines) => p("{siteName} ne sait pas encore envoyer aux impôts la ligne {lines}. Déposez cette déclaration dans votre espace professionnel.", "{siteName} ne sait pas encore envoyer aux impôts les lignes {lines}. Déposez cette déclaration dans votre espace professionnel.", count($lines), ['lines' => implode(', ', $lines)]),
			'Declaration::edi.since' => fn(string $line, string $date) => s("La ligne {line} ne s'envoie aux impôts que pour une période qui finit en {month} ou plus tard. Déposez cette déclaration dans votre espace professionnel.", ['line' => $line, 'month' => \util\DateUi::textual($date, \util\DateUi::MONTH_YEAR)]),

			'Declaration::status.transmissionPending' => s("Cette déclaration est déjà partie aux impôts. Rechargez la page pour voir où en est l'envoi."),
			'Declaration::status.alreadyDeclared' => s("Cette déclaration est déjà enregistrée comme déposée. Rechargez la page pour la voir à jour."),
			'Declaration::status.locked' => s("Cette déclaration ne peut plus être modifiée. Rechargez la page pour la voir à jour."),

			'Declaration::ediRefund.version' => s("{siteName} ne sait pas encore envoyer cette demande de remboursement aux impôts. Déposez-la dans votre espace professionnel."),
			'Declaration::ediRefund.campaign' => s("{siteName} ne peut pas envoyer aux impôts la demande de remboursement de cette déclaration, dont le formulaire est d'une année antérieure. Déposez-la dans votre espace professionnel."),
			'Declaration::ediRefund.incomplete' => s("La demande de remboursement n'est pas complète. Complétez-la avant de l'envoyer aux impôts."),
			'Declaration::ediRefund.empty' => s("La demande de remboursement ne porte aucun montant. Indiquez le remboursement demandé avant de l'envoyer aux impôts."),
			'Declaration::ediRefund.digits' => fn(int $digits) => s("Le remboursement demandé dépasse les {digits} chiffres que les impôts acceptent, par envoi comme dans l'espace professionnel. Adressez-vous à votre service des impôts des entreprises.", ['digits' => $digits]),
			'Declaration::ediRefund.minimum' => fn(int $minimum, bool $excess) => s("Les impôts ne remboursent pas un crédit inférieur à {value} sur cette période, sauf cession, cessation, décès ou entrée dans un groupe TVA. Ce crédit se reporte sur la déclaration suivante.", \util\TextUi::money($minimum, precision: 0)).($excess ? ' '.s("L'excédent de versement se rembourse sans minimum.") : ''),
			'Declaration::ediRefund.coherence' => s("Le maximum remboursable ou le crédit reportable ne correspond pas aux autres montants du cadre VII. Corrigez la déclaration avant d'envoyer la demande aux impôts."),
			'Declaration::ediRefund.firstMissing' => s("Indiquez s'il s'agit de la première demande de remboursement de la structure avant de l'envoyer aux impôts."),
			'Declaration::ediRefund.firstImputation' => s("Une première demande de remboursement se verse sur un compte bancaire, les impôts refusent son imputation sur une échéance."),
			'Declaration::ediRefund.firstProof' => s("Une première demande de remboursement cite les factures d'achat les plus importantes de la période. Choisissez-en au moins une avant de l'envoyer aux impôts."),
			'Declaration::ediRefund.firstText' => fn(int $length) => s("La ligne qui cite une des factures dépasse {length} caractères, ou contient un caractère que les impôts n'acceptent pas. Corrigez le fournisseur ou le numéro du justificatif, puis choisissez-le de nouveau dans la demande.", ['length' => $length]),
			'Declaration::ediRefund.applicant' => fn(int $length) => s("Le nom du demandeur dépasse {length} caractères, ou contient un caractère que les impôts n'acceptent pas. Corrigez-le avant d'envoyer la demande aux impôts.", ['length' => $length]),
			'Declaration::ediRefund.quality' => fn(int $length) => s("La qualité du demandeur dépasse {length} caractères, ou contient un caractère que les impôts n'acceptent pas. Corrigez-la avant d'envoyer la demande aux impôts.", ['length' => $length]),
			'Declaration::ediRefund.place' => fn(int $length) => s("Le lieu de la demande dépasse {length} caractères, ou contient un caractère que les impôts n'acceptent pas. Corrigez-le avant d'envoyer la demande aux impôts.", ['length' => $length]),
			'Declaration::ediRefund.bic' => s("Le BIC du compte à créditer manque. Saisissez-le sur le compte, puis enregistrez de nouveau la demande de remboursement."),
			'Declaration::ediRefund.holder' => fn(int $length) => s("La dénomination de la structure, qui part comme titulaire du compte, dépasse {length} caractères ou contient un caractère que les impôts n'acceptent pas. Corrigez-la dans les réglages de la structure.", ['length' => $length]),

			'DeclarationProof::proof.empty' => s("Choisissez au moins une facture d'achat."),
			'DeclarationProof::proof.maximum' => fn(int $maximum) => s("Choisissez {value} factures d'achat au plus.", $maximum),
			'DeclarationProof::proof.invoice' => s("Une des factures choisies n'est plus un justificatif d'achat en euros avec son fournisseur, son numéro, sa date, son montant et sa TVA. Complétez-la ou choisissez-en une autre."),

			'Vat::createOperations.liquidatedByClosing' => s("Les écritures de cette déclaration ont déjà été enregistrées lors de la clôture. Il n'y a rien à créer."),
			'Vat::createOperations.noFinancialYear' => s("Il n'y a pas d'exercice comptable ouvert où écrire les opérations."),
			'Vat::createOperations.rateTaxUndeclared' => s("La TVA collectée de votre comptabilité dépasse, sur une ligne de taux, la base multipliée par le taux et le montant déclaré. Corrigez l'écriture si c'est une erreur de saisie. Si vous avez facturé cette taxe, elle reste due et doit être déclarée sur la ligne du taux."),
			'Vat::createOperations.unbalanced' => s("Les écritures proposées ne sont pas équilibrées : {siteName} ne peut pas les enregistrer sans déséquilibrer votre livre-journal. C'est un défaut de notre côté, pas de votre déclaration — signalez-le nous, en précisant la période concernée."),

			default => null

		};

	}

	public static function getSuccess(string $fqn): ?string {

		return match($fqn) {

			'Declaration::saved' => s("Les données de votre déclaration ont bien été sauvegardées."),
			'Declaration::refundSaved' => s("La demande de remboursement a bien été enregistrée."),
			'Declaration::reset' => s("Votre déclaration a bien été réinitialisée aux valeurs calculées par {siteName}."),
			'Declaration::reopened' => s("La déclaration a bien été rouverte pour être corrigée."),
			'Declaration::rectified' => s("Ces ventes ont bien été indiquées comme déclarées par une rectificative."),
			'Declaration::operationsCreated' => s("Les écritures ont bien été créées !"),
			'Declaration::status.declared' => s("La déclaration a bien été enregistrée comme déposée."),
			'Declaration::status.declaredValidated' => s("La déclaration a bien été enregistrée comme déposée et les écritures qu'elle prend ont été validées."),
			'Declaration::status.accounted' => s("La déclaration a bien été enregistrée comptabilisée !"),
			'Declaration::status.paid' => s("Le paiement de la déclaration a bien été enregistré. La déclaration est maintenant close."),

			default => null

		};


	}


}
