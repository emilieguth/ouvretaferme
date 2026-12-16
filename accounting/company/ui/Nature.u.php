<?php
namespace company;

class NatureUi {

	public static function getName(string $nature): string {

		return match($nature) {
			NatureLib::SEMENCES_PLANTS => s("Semences et plants"),
			NatureLib::ENGRAIS_AMENDEMENTS => s("Engrais, amendements et terreaux"),
			NatureLib::PROTECTION_CULTURES => s("Produits de protection des cultures"),
			NatureLib::ALIMENTS_ANIMAUX => s("Aliments pour animaux"),
			NatureLib::PRODUITS_VETERINAIRES => s("Médicaments et produits vétérinaires"),
			NatureLib::HONORAIRES_VETERINAIRES => s("Actes et analyses vétérinaires"),
			NatureLib::ANIMAUX => s("Animaux achetés"),
			NatureLib::PRODUITS_PRODUCTEURS => s("Produits d'autres producteurs et artisans"),
			NatureLib::REPAS_BOISSONS => s("Café, boissons et collations"),
			NatureLib::EMBALLAGES => s("Emballages et conditionnement"),
			NatureLib::FOURNITURES_CULTURE => s("Fournitures de culture"),
			NatureLib::PETIT_OUTILLAGE => s("Outils et petit équipement"),
			NatureLib::MATERIEL_MACHINES => s("Matériel et machines"),
			NatureLib::SERRES_INSTALLATIONS => s("Serres, tunnels et installations fixes"),
			NatureLib::VEHICULES => s("Véhicules"),
			NatureLib::MOBILIER => s("Mobilier et rangements"),
			NatureLib::MATERIEL_INFORMATIQUE => s("Informatique et téléphones"),
			NatureLib::PIECES_DETACHEES => s("Pièces détachées et accessoires"),
			NatureLib::REPARATION_ENTRETIEN => s("Réparations par un professionnel"),
			NatureLib::QUINCAILLERIE => s("Quincaillerie, plomberie et électricité"),
			NatureLib::MATERIAUX_CONSTRUCTION => s("Matériaux de construction"),
			NatureLib::VETEMENTS_PROTECTION => s("Vêtements de travail et protections"),
			NatureLib::PRODUITS_ENTRETIEN => s("Produits d'entretien, d'hygiène et contre les nuisibles"),
			NatureLib::FOURNITURES_BUREAU => s("Fournitures de bureau"),
			NatureLib::ELECTRICITE => s("Électricité"),
			NatureLib::GAZ => s("Gaz"),
			NatureLib::EAU => s("Eau"),
			NatureLib::CARBURANT_POMPE => s("Carburant à la pompe"),
			NatureLib::CARBURANT_CUVE => s("GNR et fioul livrés"),
			NatureLib::HUILES_LUBRIFIANTS => s("Huiles, lubrifiants et liquides"),
			NatureLib::TELECOM_INTERNET => s("Téléphone, internet et hébergement web"),
			NatureLib::LOGICIELS => s("Logiciels et services en ligne"),
			NatureLib::HONORAIRES_CONSEIL => s("Comptabilité, conseil et honoraires"),
			NatureLib::CONTROLES_CERTIFICATION => s("Certification et contrôles"),
			NatureLib::FORMATION => s("Formation"),
			NatureLib::COTISATIONS => s("Cotisations professionnelles"),
			NatureLib::ASSURANCES => s("Assurances"),
			NatureLib::ASSURANCE_NON_DEDUCTIBLE => s("Assurance dite non déductible"),
			NatureLib::ASSURANCE_EMPRUNT => s("Assurance d'un prêt ou d'un financement"),
			NatureLib::FRAIS_BANCAIRES => s("Frais bancaires"),
			NatureLib::LOCATION_MATERIEL => s("Location de matériel et de véhicules"),
			NatureLib::FERMAGE_LOYERS => s("Fermages et loyers"),
			NatureLib::CHARGES_LOCATIVES => s("Taxe foncière et charges refacturées"),
			NatureLib::TRAVAUX_ENTREPRISE => s("Travaux faits par une entreprise"),
			NatureLib::FRAIS_PORT => s("Frais de port sur achats"),
			NatureLib::ENVOIS_COLIS => s("Envoi de colis et courrier"),
			NatureLib::DEPLACEMENTS => s("Péages et déplacements"),
			NatureLib::COMMUNICATION => s("Publicité et communication"),
			NatureLib::ACOMPTE => s("Acompte versé ou repris"),
			NatureLib::CONSIGNE => s("Consigne"),
			NatureLib::PARTS_SOCIALES => s("Parts sociales"),
			NatureLib::INDEMNITE_RECUE => s("Indemnité reçue"),
			NatureLib::ACHAT_PERSONNEL => s("Achat personnel"),
			NatureLib::AUTRE_A_CLASSER => s("Autre, à classer"),
		};

	}

}
?>
