<?php
namespace reference;

class AlertUi {

	public static function getError(string $fqn): mixed {

		return match($fqn) {

			'WebsiteDomain::internalDomain.check', 'WebsiteDomain::internalDomain.format' => s("Merci de saisir une adresse uniquement composées de caractères alphanumériques et de tirets."),
			'WebsiteDomain::internalDomain.duplicate' => s("Cette adresse est déjà utilisée par une autre structure."),
			'WebsiteDomain::internalDomain.listing' => s("Cette adresse est déjà utilisée par une autre structure."),
			'WebsiteDomain::domain.check', 'WebsiteDomain::domain.format' => s("Votre nom de domaine ne semble pas valable."),
			'WebsiteDomain::domain.reserved' => s("Ce nom de domaine appartient à {siteName}. Saisissez un nom de domaine que vous avez acheté, ou laissez ce champ vide."),
			'WebsiteDomain::domain.prefix' => s("Votre domaine doit impérativement commencer par un sous-domaine."),
			'WebsiteDomain::domain.duplicate' => s("Ce nom de domaine est déjà utilisé par une autre structure."),

			'ToolboxFertilizationMaterial::nitrogen.check' => s("La teneur en azote est un pourcentage positif."),
			'ToolboxFertilizationMaterial::phosphate.check' => s("La teneur en phosphore est un pourcentage positif."),
			'ToolboxFertilizationMaterial::potash.check' => s("La teneur en potassium est un pourcentage positif."),

			'ToolboxFertilizationYield::nitrogen.check' => s("L'azote mobilisé est une quantité réaliste en kg/ha, positive ou nulle."),
			'ToolboxFertilizationYield::phosphate.check' => s("Le phosphore mobilisé est une quantité réaliste en kg/ha, positive ou nulle."),
			'ToolboxFertilizationYield::potash.check' => s("Le potassium mobilisé est une quantité réaliste en kg/ha, positive ou nulle."),

			default => NULL

		};

	}

}
?>
