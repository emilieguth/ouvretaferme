<?php
namespace loan;

class AlertUi {

	public static function getError(string $fqn, array $options = []): mixed {

		return match($fqn) {

			'Loan::name.check' => s("Indiquez le libellé de l'emprunt, en {value} caractères au plus", Loan::model()->getPropertyRange('name')[1]),
			'Loan::accountLabel.check' => s("Le numéro de compte n'est pas valide"),
			'Loan::accountLabel.loan' => s("Le compte d'un emprunt commence par 16, hors primes de remboursement (169) et intérêts courus"),
			'Loan::bankAccount.check' => s("Choisissez un compte bancaire de la liste"),
			'Loan::bankAccount.unknown' => s("Ce compte bancaire n'est pas un compte actif de votre comptabilité"),
			'Loan::thirdParty.check' => s("Choisissez un tiers de la liste"),
			'Loan::thirdParty.unknown' => s("Ce tiers n'existe plus"),
			'Loan::capital.check' => s("Indiquez le capital emprunté"),
			'Loan::releasedAt.check' => s("Indiquez la date de déblocage"),
			'Loan::firstDueAt.check' => s("Indiquez la date de la première échéance"),
			'Loan::firstDueAt.afterRelease' => s("La première échéance doit tomber après le déblocage"),
			'Loan::dues.check' => s("Indiquez le nombre d'échéances"),
			'Loan::dues.settlement' => fn(Loan $e) => s("Le contrat doit garder une échéance après le solde du {value}", \util\DateUi::numeric($e['endedAt'], \util\DateUi::DATE)),
			'Loan::dues.realignment' => fn(Loan $e) => s("Le contrat doit garder une échéance après le recalage du {value}", \util\DateUi::numeric($e['outsideRealignedAt'], \util\DateUi::DATE)),
			'Loan::deferralType.realignment' => fn(Loan $e) => s("Avec ce différé, le capital ne serait pas remboursé à la dernière échéance du recalage du {value}", \util\DateUi::numeric($e['lastRealignedAt'], \util\DateUi::DATE)),
			'Loan::releasedAt.realignment' => fn(Loan $e) => s("L'emprunt doit être débloqué avant son premier recalage, le {value}", \util\DateUi::numeric($e['firstRealignedAt'], \util\DateUi::DATE)),
			'Loan::releasedAt.settlement' => fn(Loan $e) => s("L'emprunt doit être débloqué avant son solde du {value}", \util\DateUi::numeric($e['endedAt'], \util\DateUi::DATE)),
			'Loan::rate.check' => s("Le taux annuel doit être compris entre 0 et {value} %", Loan::model()->getPropertyRange('rate')[1]),
			'Loan::deferral.check' => s("Le différé se compte en nombre d'échéances"),
			'Loan::deferral.belowDues' => s("Le différé doit laisser au moins une échéance pour rembourser le capital"),
			'Loan::deferralType.required' => s("Choisissez un différé partiel ou total"),
			'Loan::insurance.check' => s("L'assurance doit être un montant positif"),
			'Loan::fees.check' => s("Les frais de dossier doivent être un montant positif"),
			'Loan::knownAt.check' => s("Indiquez une date valide"),
			'Loan::knownAt.withinDues' => s("Cette date doit tomber entre la première et la dernière échéance"),
			'Loan::knownCapital.check' => s("Le capital restant dû doit être un montant positif"),
			'Loan::knownCapital.knownBoth' => s("Indiquez le capital restant dû et la date à laquelle il est connu"),
			'Loan::knownCapital.aboveCapital' => s("Le capital restant dû ne peut pas dépasser le capital emprunté"),
			'Loan::endedAt.required' => s("Indiquez la date du solde"),
			'Loan::endedAt.check' => s("Indiquez une date valide"),
			'Loan::endedAt.withinDues' => fn(Loan $e) => s("Le solde doit tomber entre le déblocage du {start} et la dernière échéance du {end}", ['start' => \util\DateUi::numeric($e['releasedAt'], \util\DateUi::DATE), 'end' => \util\DateUi::numeric($e['lastDueAt'], \util\DateUi::DATE)]),
			'Loan::endedAt.afterRealignment' => s("Le solde doit tomber après le dernier recalage de l'emprunt"),

			'Reading::documentMissing' => s("Choisissez le document à envoyer"),
			'Reading::documentRealService' => s("Une structure de formation saisit ses emprunts manuellement"),
			'Reading::documentTest' => s("Une structure de test saisit ses emprunts manuellement"),
			// Le poids au dixième supérieur : arrondi au plus proche, un document à peine trop lourd se dirait du poids de la limite.
			// Le texte que reçoit le navigateur porte `{size}`, qu'il remplace par le poids du fichier qu'il refuse
			'Reading::documentSize' => fn(int|string $size) => s("Ce document pèse {size}, au-delà des {max} acceptés", ['size' => \util\TextUi::size(is_int($size) ? \util\TextUi::number(ceil($size / 1024 / 1024 * 10) / 10, NULL) : $size), 'max' => \util\TextUi::size(LoanSetting::DOCUMENT_SIZE_MAX)]),
			'Reading::documentFormat' => fn(string $filename) => s("Le fichier <i>{name}</i> n'est pas un PDF", ['name' => encode($filename)]),
			'Reading::documentLocked' => fn(string $filename) => s("Le fichier <i>{name}</i> est protégé par un mot de passe", ['name' => encode($filename)]),
			'Reading::documentUnreadable' => fn(string $filename) => s("Le fichier <i>{name}</i> n'a pas pu être ouvert. Téléchargez-le de nouveau depuis votre banque, il est peut-être incomplet.", ['name' => encode($filename)]),
			'Reading::documentPages' => fn(string $filename) => s("Le fichier <i>{name}</i> dépasse {value} pages", ['name' => encode($filename), 'value' => LoanSetting::DOCUMENT_PAGES_MAX]),
			'Reading::documentProcessing' => s("{value} documents sont déjà en cours de lecture. Envoyez celui-ci quand leur lecture sera terminée.", LoanSetting::READING_MAX),

			'Realignment::date.check' => s("Indiquez la date du recalage"),
			'Realignment::date.withinDues' => fn(Realignment $e) => s("Le recalage doit tomber entre le déblocage du {start} et la dernière échéance du {end}", ['start' => \util\DateUi::numeric($e['loan']['releasedAt'], \util\DateUi::DATE), 'end' => \util\DateUi::numeric($e['lastDueAt'], \util\DateUi::DATE)]),
			'Realignment::date.afterLast' => fn(Realignment $e) => s("Le recalage ne peut être daté qu'après le précédent recalage du {value}", \util\DateUi::numeric($e['lastRealignedAt'], \util\DateUi::DATE)),
			'Realignment::date.taken' => s("L'emprunt est déjà recalé à cette date"),
			'Realignment::capital.check' => s("Indiquez le capital restant dû"),
			'Realignment::capital.settled' => s("Un emprunt qui ne doit plus rien se solde"),
			'Realignment::rate.check' => s("Le taux annuel doit être compris entre 0 et {value} %", Realignment::model()->getPropertyRange('rate')[1]),
			'Realignment::dues.check' => s("Indiquez le nombre d'échéances qui restent après cette date"),
			'Realignment::dues.amortized' => s("Avec si peu d'échéances, le capital ne serait pas remboursé à la dernière"),
			'Realignment::dues.withinBounds' => s("L'emprunt ne peut pas compter plus de {value} échéances en tout", Loan::model()->getPropertyRange('dues')[1]),

			default => NULL

		};

	}

	public static function getSuccess(string $fqn): ?string {

		return match($fqn) {

			'Loan::created' => s("L'emprunt a bien été créé"),
			'Loan::updated' => s("L'emprunt a bien été modifié"),
			'Loan::signed' => s("Le contrat de l'emprunt est signé"),
			'Loan::deleted' => s("L'emprunt a bien été supprimé"),
			'Loan::settled' => s("L'emprunt est soldé"),
			'Loan::unsettled' => s("Le solde de l'emprunt est annulé"),
			'Realignment::created' => s("L'emprunt a bien été recalé"),
			'Realignment::updated' => s("Le recalage a bien été modifié"),
			'Realignment::deleted' => s("Le recalage a bien été supprimé"),

			default => NULL

		};

	}

}
?>
