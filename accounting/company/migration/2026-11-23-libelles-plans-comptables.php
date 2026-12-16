<?php
return new class extends \data\UpgradeLib {

	/*
	 * Les libellés abîmés des plans génériques, ceux que lit un exercice neuf (`PlanLib::getLastByType()`). Plan général :
	 * mot coupé par un espace ou tronqué, retour à la ligne, libellé d'un compte voisin (174, 281, 2722). Plans agricole et
	 * association : faute d'orthographe, libellé coupé, retour à la ligne. Les plans des exercices ouverts les reçoivent par `MigrateLib::do327`, qui porte lui-même ses
	 * libellés et ne dépend donc pas de l'ordre entre les deux.
	 *
	 * Un libellé ne change que sur le plan du type où il a été livré, et que s'il est encore celui qui a été livré :
	 * un même numéro porte un autre libellé d'un plan à l'autre.
	 */

	private const array LABELS = [
		\company\Plan::AGRICULTURAL => [
			['139', 'Amortissement des subventions d\'investissements inscrites au résultat', 'Amortissement des subventions d\'investissement inscrites au résultat'],
			['2157', 'Agencement et aménagements du matériel et outillage', 'Agencements et aménagements du matériel et outillage'],
			['2181', 'Installations générales. agencements, aménagement divers', 'Installations générales, agencements, aménagements divers'],
			['23', 'Immobilisations en cours, avantes et acomptes', 'Immobilisations en cours et avances et acomptes'],
			['2461', 'Plantation pérennes sur sol propre', 'Plantations pérennes sur sol propre'],
			['2465', 'Plantation pérennes sur sol d’autrui', 'Plantations pérennes sur sol d’autrui'],
			['281', 'Amortissement des immobilisations corporelles (hors bien vivants)', 'Amortissements des immobilisations corporelles (hors biens vivants)'],
			['2818', 'Autres immobilisations corporelles (hors bien vivants)', 'Autres immobilisations corporelles (hors biens vivants)'],
			['438', 'Organismes sociaux - charges à payer et produit à recevoir', 'Organismes sociaux - charges à payer et produits à recevoir'],
			['4954', 'Opérations faites en commun (autres communautés d’exploitation à objets)', 'Opérations faites en commun (autres communautés d’exploitation à objets particuliers)'],
			['6019', 'Produits oeunologiques', 'Produits œnologiques'],
			['60315', 'Variation stocks produit vétérinaire', 'Variation stocks produits vétérinaires'],
			['604', 'ACHAT D’ANIMAUX', 'Achats d’animaux'],
			['6063', 'Fourniture d’entretien et petit équipement', 'Fournitures d’entretien et de petit équipement'],
			['6185', 'Frais de colloques, séminaires, conférence', 'Frais de colloques, séminaires, conférences'],
			['6284', 'Cotisations Professionnelles (production animales)', 'Cotisations professionnelles (productions animales)'],
			['634', 'Taxe spécifiques sur les produits de l’exploitation', 'Taxes spécifiques sur les produits de l’exploitation'],
			['6357', 'Droits d’enregistrements et de timbres', 'Droits d’enregistrement et de timbre'],
			['686', "Dotations aux amortissements, aux dépréciations et aux provisions (à inscrire dans les\ncharges financières)", 'Dotations aux amortissements, aux dépréciations et aux provisions (à inscrire dans les charges financières)'],
			['687', "Dotations aux amortissements, aux dépréciations et aux provisions (à inscrire dans les\ncharges exceptionnelles)", 'Dotations aux amortissements, aux dépréciations et aux provisions (à inscrire dans les charges exceptionnelles)'],
		],
		\company\Plan::ASSOCIATION => [
			['194', 'Fonds dédiés sur subventions fonctionnement', 'Fonds dédiés sur subventions d’exploitation'],
			['23', 'Immobilisations en cours, avantes et acomptes', 'Immobilisations en cours, avances et acomptes'],
			['6063', 'Fournitures d’entretien et petit équipement', 'Fournitures d’entretien et de petit équipement'],
			['75413', 'Abandons express de revenus ou de produits', 'Abandons exprès de revenus ou de produits'],
			['7718', 'Autres produits exceptionnel sur opération de gestion', 'Autres produits exceptionnels sur opérations de gestion'],
			['789', 'Utilisations fonds reportés et des fonds dédiés', 'Utilisations de fonds reportés et de fonds dédiés'],
			['861', 'Mise à dispositions gratuites de biens', 'Mises à disposition gratuite de biens'],
		],
		\company\Plan::GENERAL => [
			['1518', 'Autres provis ions pour risques', 'Autres provisions pour risques'],
			['1524', "Provisions pour renouvellement des immobilisations - entreprises\nconcessionnaires", 'Provisions pour renouvellement des immobilisations - entreprises concessionnaires'],
			['1638', 'Intérêts courus sur autres emprunts obligat', 'Intérêts courus sur autres emprunts obligataires'],
			['1658', 'Intérêts courus sur dépôts et cautionnem ents reçus', 'Intérêts courus sur dépôts et cautionnements reçus'],
			['174', 'Dettes rattachées à des participations - groupe', 'Dettes rattachées à des participations - hors groupe'],
			['2013', "Frais d'augmentation de capital et d'opérations diverses - fusions, scissions,\ntransformations", 'Frais d\'augmentation de capital et d\'opérations diverses - fusions, scissions, transformations'],
			['205', "Concessions et droits similaires, brevets, licences, marques, procédés, solutions\ninformatiques, droits et valeurs similaires", 'Concessions et droits similaires, brevets, licences, marques, procédés, solutions informatiques, droits et valeurs similaires'],
			['2081', 'Mali de fusion sur actifs incorp orels', 'Mali de fusion sur actifs incorporels'],
			['2183', 'Matériel de bureau et matériel informatiqu', 'Matériel de bureau et matériel informatique'],
			['2676', 'Avanc es consolidables', 'Avances consolidables'],
			['271', "Titres immobilisés autres que les titres immobilisés de l'activité de portefeuille (droit de\npropriété)", 'Titres immobilisés autres que les titres immobilisés de l\'activité de portefeuille (droit de propriété)'],
			['2718', 'Autres ti tres', 'Autres titres'],
			['2722', 'Titres immobilisés (droit de créance)', 'Bons'],
			['2772', 'Actions propres ou pa rts propres en voie d’annulation', 'Actions propres ou parts propres en voie d’annulation'],
			['280', "Amortissements des immobilisations incorporelles et des frais d’établissement (même\nventilation que celle du compte 20)", 'Amortissements des immobilisations incorporelles et des frais d’établissement (même ventilation que celle du compte 20)'],
			['2805', "Concessions et droits similaires, brevets, licences, solutions informatiques,\ndroits et valeurs similaires", 'Concessions et droits similaires, brevets, licences, solutions informatiques, droits et valeurs similaires'],
			['281', 'Autres immobilisations incorporelles', 'Amortissements des immobilisations corporelles (même ventilation que celle du compte 21)'],
			['2812', "Agencements, aménagements de terrains (même ventilation que celle du\ncompte 212)", 'Agencements, aménagements de terrains (même ventilation que celle du compte 212)'],
			['2815', "Installations, matériel et outillage industriels (même ventilation que celle du\ncompte 215)", 'Installations, matériel et outillage industriels (même ventilation que celle du compte 215)'],
			['2967', "Créances rattachées à des participations (même ventilation que celle du compte\n267)", 'Créances rattachées à des participations (même ventilation que celle du compte 267)'],
			['2968', "Créances rattachées à des sociétés en participation (même ventilation que celle\ndu compte 268)", 'Créances rattachées à des sociétés en participation (même ventilation que celle du compte 268)'],
			['2971', "Titres immobilisés autres que les titres immobilisés de l'activité de portefeuille\n(droit de propriété)", 'Titres immobilisés autres que les titres immobilisés de l\'activité de portefeuille (droit de propriété)'],
			['38', "stocks en voie d'acheminement, mis en\ndépôt ou donnés en consignation", 'Stocks en voie d\'acheminement, mis en dépôt ou donnés en consignation'],
			['4047', 'Fournisseurs d\'imm obilisations - Retenues de garantie', 'Fournisseurs d\'immobilisations - Retenues de garantie'],
			['40974', 'Fournisseurs d\'immob ilisations', 'Fournisseurs d\'immobilisations'],
			['4886', 'Charg', 'Charges'],
			['5021', "Actions destinées à être attribuées aux employés et affectées à des plans\ndéterminés", 'Actions destinées à être attribuées aux employés et affectées à des plans déterminés'],
			['5022', "Actions disponibles pour être attribuées aux employés ou pour la régularisation\nd es cours de bourse", 'Actions disponibles pour être attribuées aux employés ou pour la régularisation des cours de bourse'],
			['5088', 'Intérêts courus sur obligations, bons e t valeurs assimilés', 'Intérêts courus sur obligations, bons et valeurs assimilés'],
			['5198', 'Intérêts courus sur concours banca ires courants', 'Intérêts courus sur concours bancaires courants'],
			['608', "regroupement des frais accessoires incorporés aux\nachats", 'Regroupement des frais accessoires incorporés aux achats'],
			['609', "Rabais, remises et ristournes obtenus sur achats (même ventilation que celle du compte\n60)", 'Rabais, remises et ristournes obtenus sur achats (même ventilation que celle du compte 60)'],
			['6281', 'Concours divers (c otisations)', 'Concours divers (cotisations)'],
			['6414', 'ndemnités et avantages divers', 'Indemnités et avantages divers'],
			['651', "Redevances pour concessions, brevets, licences, marques, procédés, solutions\ninformatiques, droits et valeurs similaires", 'Redevances pour concessions, brevets, licences, marques, procédés, solutions informatiques, droits et valeurs similaires'],
			['6511', "Redevances pour concessions, brevets, licences, marques, procédés, solutions\ninformatiques", 'Redevances pour concessions, brevets, licences, marques, procédés, solutions informatiques'],
			['6518', 'Au tres droits et valeurs similaires', 'Autres droits et valeurs similaires'],
			['6551', 'Quote- part de bénéfice transférée - comptabilité du gérant', 'Quote-part de bénéfice transférée - comptabilité du gérant'],
			['6555', 'Quote- part de perte supportée - comptabilité des associés non gérants', 'Quote-part de perte supportée - comptabilité des associés non gérants'],
			['6583', 'Malis provenant de clauses d’indexatio', 'Malis provenant de clauses d’indexation'],
			['66117', 'Intérêts des dettes r attachées à des participations', 'Intérêts des dettes rattachées à des participations'],
			['6683', "Mali provenant du rachat par l’entité d’actions et obligations émises par elle-\nmême", 'Mali provenant du rachat par l’entité d’actions et obligations émises par elle-même'],
			['672', 'charges sur exercices antérieurs', 'Charges sur exercices antérieurs'],
			['681', "Dotations aux amortissements, aux dépréciations et aux provisions (à inscrire dans les\ncharges d'exploitation)", 'Dotations aux amortissements, aux dépréciations et aux provisions (à inscrire dans les charges d\'exploitation)'],
			['751', "Redevances pour concessions, brevets, licences, marques, procédés, solutions\ninformatiques, droits et valeurs similaires", 'Redevances pour concessions, brevets, licences, marques, procédés, solutions informatiques, droits et valeurs similaires'],
			['7511', "Redevances pour concessions, brevets, licences, marques, procédés, solutions\ninformatiques", 'Redevances pour concessions, brevets, licences, marques, procédés, solutions informatiques'],
			['7551', 'Quote- part de perte transférée - comptabilité du gérant', 'Quote-part de perte transférée - comptabilité du gérant'],
			['7555', 'Quote- part de bénéfice attribuée - comptabilité des associés non- gérants', 'Quote-part de bénéfice attribuée - comptabilité des associés non-gérants'],
			['7617', 'Revenus des créance s rattachées à des participations', 'Revenus des créances rattachées à des participations'],
			['7683', "Bonis provenant du rachat par l’entreprise d’actions et d’obligations émises par\nelle-même", 'Bonis provenant du rachat par l’entreprise d’actions et d’obligations émises par elle-même'],
			['772', 'produits sur exercices antérieurs', 'Produits sur exercices antérieurs'],
			['781', "Reprises sur amortissements, dépréciations et provisions (à inscrire dans les produits\nd'exploitation)", 'Reprises sur amortissements, dépréciations et provisions (à inscrire dans les produits d\'exploitation)'],
		],
	];

	public function check(): bool {

		return $this->getRemaining() === [];

	}

	public function run(): void {

		foreach($this->getRemaining() as [$eGenericAccount, $description]) {

			$fw = new \FailWatch();

			$eGenericAccount->build(['description'], ['description' => $description]);

			$fw->validate();

			\company\GenericAccountLib::update($eGenericAccount, ['description']);

			echo 'Plan générique '.$eGenericAccount['type'].' : '.$eGenericAccount['class'].' corrigé'."\n";

		}

	}

	private function getRemaining(): array {

		if(\structure\StructureSetting::hasAccountingApp() === FALSE) {
			return [];
		}

		$remaining = [];

		foreach(self::LABELS as $type => $labels) {

			$ePlan = \company\PlanLib::getLastByType($type);

			if($ePlan->empty()) {
				continue;
			}

			$cGenericAccount = \company\GenericAccount::model()
				->select(\company\GenericAccount::getSelection())
				->wherePlan($ePlan)
				->whereClass('IN', array_column($labels, 0))
				->getCollection(index: 'class');

			foreach($labels as [$class, $descriptionDelivered, $description]) {

				if(
					$cGenericAccount->offsetExists($class) and
					$cGenericAccount[$class]['description'] === $descriptionDelivered
				) {
					$remaining[] = [$cGenericAccount[$class], $description];
				}

			}

		}

		return $remaining;

	}

};
?>
