<?php
namespace asset;

class DevObserverUi {

	public static function apiLabels(): array {

		return [
			'asset' => [
				'title' => s('Immobilisations et amortissements'),
				'description' => s("Vos immobilisations et subventions, avec leur plan d'amortissement et leurs dépréciations.")
			],
			'asset\Asset' => [
				'title' => s('Immobilisations'),
				'plural' => s('immobilisations'),
				'singular' => s('immobilisation'),
				'gender' => 'f',
				'description' => s('Les immobilisations et subventions de votre structure, avec leurs modes et durées d\'amortissement. Les durées sont exprimées en mois. Lire une immobilisation donne aussi son plan d\'amortissement et ses dépréciations.')
			],
			'asset\Amortization' => [
				'title' => s('Dotations aux amortissements'),
				'plural' => s('dotations aux amortissements'),
				'singular' => s('dotation aux amortissements'),
				'gender' => 'f',
				'description' => s('Les dotations calculées pour une immobilisation, économiques ou dérogatoires, rattachées à l\'exercice qui les porte. Embarquées dans le champ amortizations d\'une immobilisation.')
			],
			'asset\Depreciation' => [
				'title' => s('Dépréciations'),
				'plural' => s('dépréciations'),
				'singular' => s('dépréciation'),
				'gender' => 'f',
				'description' => s('Les dépréciations constatées sur une immobilisation, et leur date de reprise le cas échéant. Embarquées dans le champ depreciations d\'une immobilisation.')
			],
			'asset\Revision' => [
				'title' => s('Révisions de plan'),
				'plural' => s('révisions de plan'),
				'singular' => s('révision de plan'),
				'gender' => 'f',
				'description' => s('Les décisions qui ont modifié le plan d\'amortissement d\'une immobilisation en cours de vie : durée, valeur, valeur résiduelle ou dépréciation. Chacune est rattachée à l\'exercice qui l\'a prise et porte la base du segment ouvert à cette date. Embarquées dans le champ revisions d\'une immobilisation.')
			],
			'asset\Allocation' => [
				'title' => s('Affectations de subvention'),
				'plural' => s('affectations de subvention'),
				'singular' => s('affectation de subvention'),
				'gender' => 'f',
				'description' => s('La part d\'une subvention affectée à un bien qu\'elle finance, et ce qui en a déjà été viré au résultat. Une affectation ne se rattache à aucun exercice : elle vit tant que le bien est là, chaque exercice ne faisant qu\'avancer amountRecovered. Embarquées dans les champs allocations et grants d\'une immobilisation.')
			]
		];

	}

	/** Les collections embarquées dans une immobilisation lue par son identifiant. */
	public static function apiFields(): array {

		return [
			'asset\Asset' => [
				'amortizations' => [
					'type' => 'array',
					'description' => s("Plan d'amortissement, une dotation par exercice"),
					'items' => ['$ref' => '#/components/schemas/Amortization'],
				],
				'depreciations' => [
					'type' => 'array',
					'description' => s("Dépréciations constatées, et leur reprise le cas échéant"),
					'items' => ['$ref' => '#/components/schemas/Depreciation'],
				],
				'revisions' => [
					'type' => 'array',
					'description' => s("Révisions du plan d'amortissement, dans l'ordre où elles ont été décidées"),
					'items' => ['$ref' => '#/components/schemas/Revision'],
				],
				'allocations' => [
					'type' => 'array',
					'description' => s("Sur une subvention, les biens qu'elle finance et la part affectée à chacun"),
					'items' => ['$ref' => '#/components/schemas/Allocation'],
				],
				'grants' => [
					'type' => 'array',
					'description' => s("Sur un bien, les subventions qui le financent et la part affectée par chacune"),
					'items' => ['$ref' => '#/components/schemas/Allocation'],
				],
			],
		];

	}

}
?>
