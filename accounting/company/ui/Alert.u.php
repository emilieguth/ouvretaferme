<?php
namespace company;

class AlertUi {

	public static function getError(string $fqn, array $options): mixed {

		return match($fqn) {

			'Company::initialize.noPlan' => s("Veuillez choisir le plan qui s'appliquera sur votre structure !"),

			'Onboarding::siret.check' => s("Aucune structure n'a été trouvée pour ce numéro SIRET. Vérifiez-le puis réessayez."),
			'Onboarding::legalCategory.check' => s("Choisissez la forme juridique de votre structure."),
			'Onboarding::legalName.empty' => s("Indiquez la raison sociale de votre structure."),
			'Onboarding::notInstalled' => new OnboardingUi()->getNotInstalled($options['producerType']),
			'Onboarding::accountingTables' => s("Le module de gestion ne peut pas être activé sur cette structure, dont la base porte déjà des tables de comptabilité."),
			'Onboarding::legalCategory.missing' => s("Renseignez d'abord la forme juridique de votre structure à la première étape."),
			'Onboarding::hasVat.missing' => s("Indiquez d'abord à la première étape si votre structure est redevable de la TVA."),

			'Reset::closed' => s("Votre comptabilité a changé pendant la réinitialisation, qui n'a rien effacé. Rechargez la page pour voir ce qui l'empêche maintenant."),

			'AccountingHelp::realService' => AccountingHelpUi::getRealServiceRefusal(),
			'AccountingHelp::alreadyPending' => s("Une demande est déjà en cours pour votre structure."),
			'AccountingHelp::alreadyDone' => s("Cette demande a été traitée. Pour nous écrire à nouveau, faites une nouvelle demande."),
			'AccountingHelp::notSubscribed' => s("Cette aide personnalisée est disponible avec un abonnement à une offre Gestion ou Pilotage."),
			'AccountingHelp::tooMany' => s("Vous pouvez envoyer {value} fichiers au plus à la fois.", \help\FileLib::MAX_FILES),
			'AccountingHelp::tooBig', 'AccountingHelp::requestTooBig' => s("Vos fichiers dépassent {value} Mo au total. Envoyez les plus lourds dans un second temps, depuis la page de votre demande.", (int)(\help\FileLib::MAX_TOTAL_SIZE / 1024 / 1024)),
			'AccountingHelp::nothingToSend' => s("Aucun message n'attend d'être envoyé."),
			'AccountingHelp::draftsChanged' => s("Les messages à envoyer ont changé depuis l'ouverture de cette fenêtre. Fermez-la et relisez-les avant d'envoyer."),
			'AccountingHelp::status.check' => s("Choisissez l'état de la demande après l'envoi."),
			'AccountingHelp::software.check' => s("Choisissez le logiciel de votre cabinet dans la liste."),
			'AccountingHelp::softwareOther.check', 'AccountingHelp::softwareOther.required' => s("Indiquez le nom du logiciel de votre cabinet."),

			'DictionaryItem::ranking.check', 'DictionaryItem::ranking.list' => s("Cette réponse ne porte pas une nature et un degré de confiance de la liste."),
			'DictionaryItem::natureRemoved.check' => s("Cette nature n'est pas dans la liste des natures d'achat."),
			'DictionaryItem::natureDecided.check', 'DictionaryItem::natureDecided.list' => s("Cette nature n'est pas dans la liste des natures d'achat."),
			'DictionaryItem::natureRemoved.shared' => s("La nature de cet article a changé depuis l'ouverture de la fiche. Rouvrez-la avant de la retirer."),

			'ExchangeRate::currency.check', 'ExchangeRate::currency.code' => s("La devise n'est pas un code ISO 4217 de trois lettres majuscules."),
			'ExchangeRate::date.check' => s("Le jour de publication n'est pas une date entre le 4 janvier 1999 et aujourd'hui."),
			'ExchangeRate::rate.check' => s("Le taux n'est pas un nombre positif à six décimales au plus."),
			default => null

		};

	}

	public static function getSuccess(string $fqn): ?string {

		return match($fqn) {

			'Company::created' => s("Votre structure a bien été configurée, à vous de jouer !"),

			'AccountingHelp::created' => s("Votre demande nous est bien parvenue, nous revenons vers vous rapidement !"),

			'ProofAddress::accepted' => s("Vous pouvez utiliser l'adresse de dépôt."),

			default => null

		};


	}

}
?>
