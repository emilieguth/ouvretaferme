<?php
namespace taxReturn;

Class AlertUi {
	public static function getError(string $fqn): mixed {

		return match($fqn) {

			'Entry::code.check' => s("Cette case ne se saisit pas."),
			'Entry::key.check' => s("Cette ligne ne se saisit pas."),
			'Entry::key.individual' => s("Cette ligne ne se saisit que pour une entreprise individuelle."),
			'Entry::label.empty' => s("Donnez un libellé à la ligne."),
			'Entry::associate.check' => s("Cet associé n'existe pas dans cet exercice."),
			'Entry::value.check' => s("Saisissez un montant valide."),
			'Entry::value.positive' => s("Saisissez un montant positif ou nul."),
			'Entry::value.empty' => s("Saisissez un montant."),
			'Entry::label.check' => s("Le libellé est trop long."),
			'Entry::value.integer' => s("Saisissez un nombre entier."),
			'Entry::value.column' => s("Saisissez un montant positif ou nul, la sous-colonne dit déjà s'il s'agit d'un bénéfice ou d'un déficit."),
			'Entry::workforce.check' => s("Saisissez un effectif valide."),
			'Entry::workforce.empty' => s("Saisissez un effectif."),
			'Entry::value.area' => s("Saisissez des hectares entiers et des ares de 0 à 99."),
			'Entry::value.rate' => s("Saisissez un taux en pourcentage, avec deux décimales au plus."),
			'Entry::value.boolean' => s("Cette case se coche ou se décoche."),
			'Entry::value.percent' => s("Saisissez un pourcentage de 0 à 100."),
			'Entry::value.choice' => s("Choisissez une valeur de la liste."),
			'Entry::value.liability' => s("Choisissez un assujettissement total ou partiel."),
			'Entry::text.check' => s("Le texte est trop long."),
			'Entry::text.date' => s("Saisissez une date valide."),
			'Entry::text.afterDisposal' => s("La date d'acquisition ne peut pas suivre la date de cession."),

			'Associate::type.check' => s("Indiquez si l'associé est une personne physique ou une société."),
			'Associate::thirdParty.check' => s("Ce tiers n'existe pas."),
			'Associate::title.check', 'Associate::title.empty' => s("Indiquez le titre de l'associé."),
			'Associate::lastName.check' => s("Le nom de famille est trop long."),
			'Associate::lastName.empty' => s("Saisissez le nom de famille."),
			'Associate::usageName.check' => s("Le nom d'usage est trop long."),
			'Associate::usageName.tooLong' => s("Les impôts acceptent un nom d'usage de {value} caractères au plus.", ['value' => \company\DgfipLib::NAME_LENGTH]),
			'Associate::firstNames.check' => s("Les prénoms sont trop longs."),
			'Associate::firstNames.tooLong' => s("Les impôts acceptent un nom et des prénoms de {value} caractères au plus à eux deux, espace comprise.", ['value' => \company\DgfipLib::NAME_LENGTH]),
			'Associate::firstNames.empty' => s("Saisissez les prénoms."),
			'Associate::birthDate.check' => s("Saisissez une date de naissance valide."),
			'Associate::birthDate.empty' => s("Saisissez la date de naissance."),
			'Associate::birthCity.check' => s("La commune de naissance est trop longue."),
			'Associate::birthCity.tooLong' => s("Les impôts acceptent une commune de naissance de {value} caractères au plus.", ['value' => \company\DgfipLib::NAME_LENGTH]),
			'Associate::birthCity.empty' => s("Saisissez la commune de naissance."),
			'Associate::birthDepartment.check' => s("Saisissez le numéro du département, en trois caractères au plus."),
			'Associate::birthCountry.check', 'Associate::birthCountry.empty' => s("Choisissez le pays de naissance."),
			'Associate::legalCategory.check', 'Associate::legalCategory.empty' => s("Choisissez la forme juridique."),
			'Associate::legalName.check' => s("La dénomination est trop longue."),
			'Associate::legalName.tooLong' => s("Les impôts acceptent une dénomination de {value} caractères au plus.", ['value' => \company\DgfipLib::NAME_LENGTH]),
			'Associate::legalName.empty' => s("Saisissez la dénomination."),
			'Associate::siren.check' => s("Le numéro SIREN compte neuf chiffres."),
			'Associate::siren.key' => s("Ce numéro SIREN n'existe pas, vérifiez sa saisie."),
			'Associate::street1.check' => s("Saisissez l'adresse."),
			'Associate::street1.tooLong' => s("Les impôts acceptent une voie de {value} caractères au plus, sans compter le numéro.", ['value' => TdfcLib::STREET_NAME_LENGTH]),
			'Associate::street2.check' => s("Le complément d'adresse est trop long."),
			'Associate::street2.tooLong' => s("Les impôts acceptent un complément d'adresse de {value} caractères au plus.", ['value' => \company\DgfipLib::NAME_LENGTH]),
			'Associate::postcode.check' => s("Saisissez le code postal."),
			'Associate::postcode.france' => s("Un code postal en France compte cinq chiffres."),
			'Associate::postcode.tooLong' => s("Les impôts acceptent un code postal de {value} caractères au plus.", ['value' => TdfcLib::POSTCODE_LENGTH]),
			'Associate::city.check' => s("Saisissez la ville."),
			'Associate::city.tooLong' => s("Les impôts acceptent une ville de {value} caractères au plus.", ['value' => \company\DgfipLib::NAME_LENGTH]),
			'Associate::country.check' => s("Choisissez le pays."),
			'Associate::quality.check' => s("Indiquez la qualité de l'associé."),
			'Associate::capitalShare.check' => s("Saisissez une part du capital entre 0 et 100 %."),
			'Associate::shares.check' => s("Saisissez un nombre de parts positif ou nul."),
			'Associate::profitShare.check' => s("Saisissez des droits dans les bénéfices entre 0 et 100 %."),
			'Associate::compensation.check' => s("Saisissez des appointements positifs ou nuls, en euros entiers."),
			'Associate::interest.check' => s("Saisissez des intérêts positifs ou nuls, en euros entiers."),
			'Associate::youngFarmerAllowance.check' => s("Saisissez un abattement positif ou nul, en euros entiers."),

			'Subsidiary::legalCategory.check' => s("Choisissez la forme juridique."),
			'Subsidiary::legalName.check' => s("Saisissez une dénomination de 200 caractères au plus."),
			'Subsidiary::siren.check' => s("Le numéro SIREN compte neuf chiffres."),
			'Subsidiary::siren.key' => s("Ce numéro SIREN n'existe pas, vérifiez sa saisie."),
			'Subsidiary::share.check' => s("Saisissez une détention entre 0 et 100 %."),
			'Subsidiary::shares.check' => s("Saisissez un nombre de parts ou d'actions positif ou nul."),
			'Subsidiary::street1.check' => s("Saisissez l'adresse."),
			'Subsidiary::street2.check' => s("Le complément d'adresse est trop long."),
			'Subsidiary::postcode.check' => s("Saisissez le code postal."),
			'Subsidiary::city.check' => s("Saisissez la ville."),
			'Subsidiary::country.check' => s("Choisissez le pays."),

			'Deposit::depositedOn.check' => s("Saisissez une date de dépôt valide."),
			'Deposit::depositedOn.period' => s("La date de dépôt se situe entre la fin de l'exercice et aujourd'hui."),
			'Deposit::deposited' => s("Cette liasse est déjà déposée. Rechargez la page pour la voir."),
			'Deposit::blocking' => s("Des contrôles bloquent le dépôt. Rechargez la page pour les voir."),
			'Deposit::confirm' => s("Confirmez les alertes de la liasse."),
			'Deposit::pdf' => s("Le PDF de la liasse n'a pas pu être créé. Réessayez dans quelques instants."),
			'Deposit::send.pending' => s("La liasse est déjà partie aux impôts et attend leur réponse. Rechargez la page pour la suivre."),
			'Deposit::send.accepted' => s("Les impôts ont déjà accepté une liasse pour cet exercice. Rechargez la page pour la voir."),
			'Deposit::send.check' => s("Des contrôles bloquent l'envoi. Rechargez la page pour les voir."),
			'Deposit::send.mandate' => s("Le mandat de télétransmission reste à donner à l'étape Autoriser."),
			'Deposit::withdraw.pending' => s("La liasse attend la réponse des impôts, elle ne revient pas au brouillon avant."),

			default => null

		};

	}

	public static function getSuccess(string $fqn): ?string {

		return match($fqn) {

			'Deposit::created' => s("La liasse est marquée déposée."),
			'Deposit::updated' => s("La date du dépôt est corrigée."),
			'Deposit::withdrawn' => s("La liasse est revenue au brouillon."),

			default => null

		};


	}


}
