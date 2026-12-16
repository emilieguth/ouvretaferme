<?php
namespace data;

/**
 * Test-sentinelle : chaque colonne qui peut porter une donnée personnelle ou un secret a sa règle
 * d'anonymisation (`AnonymizeSetting`, et le `Data.o.php` de chaque package fermé).
 *
 * La copie anonymisée part chez une développeuse qui n'a le droit de lire en clair que la structure
 * 7. Une colonne ajoutée demain sans règle partirait en clair, sans erreur et sans que personne le
 * voie : c'est ce test qui l'apprend à celui qui l'ajoute, au moment où il l'ajoute. Le script
 * d'export refuse de son côté toute colonne réelle sans règle, mais il ne tourne que sur le poste qui exporte,
 * longtemps après.
 *
 * Il compare dans les deux sens : la colonne sans règle, et la règle dont la colonne a disparu. Une
 * règle peut nommer une colonne d'un type qui ne se déclare pas (une date de naissance) : elle
 * s'applique, mais son absence ne serait pas vue.
 *
 * Les colonnes qui désignent un fichier du stockage se dérivent des types de média
 * (`MediaSetting::$types`, et ceux des packages fermés par `MediaLib::getObserverTypes()`) : chacune
 * doit être en `FAKE_HASH`, avec son type en libellé. Ce que la dérivation ne voit pas : une colonne
 * qui cite le hash d'un type sans en être la colonne désignée (`UserAvatar.photo`), qui se déclare
 * de soi-même, et le hash cité dans un texte (`editor`).
 *
 * Lancement : dev/test package=data file=AnonymizeSentinel
 */
class AnonymizeSentinelTest extends \Test {

	const RULES = [
		AnonymizeSetting::KEEP,
		AnonymizeSetting::FAKE,
		AnonymizeSetting::FAKE_SLUG,
		AnonymizeSetting::FAKE_EMAIL,
		AnonymizeSetting::FAKE_PHONE,
		AnonymizeSetting::CLEAR,
		AnonymizeSetting::SECRET,
		AnonymizeSetting::ACCOUNT,
		AnonymizeSetting::REFERENCE,
		AnonymizeSetting::FAKE_HASH,
	];

	const TRUNCATES = [
		AnonymizeSetting::TRUNCATE_ALL,
		AnonymizeSetting::TRUNCATE_EXCEPT_7,
	];

	/**
	 * @return array<string, \ModuleModel>
	 */
	private function getModels(): array {
		return AnonymizeLib::getModels(FALSE) + AnonymizeLib::getModels(TRUE);
	}

	public function testEveryColumnHasRule(): void {

		$rules = AnonymizeLib::getRules();
		$modulesTruncate = AnonymizeLib::getModulesTruncate();
		$undeclared = [];

		foreach($this->getModels() as $class => $model) {

			if(array_key_exists($class, $modulesTruncate)) {
				continue;
			}

			foreach(AnonymizeLib::getPropertiesDeclared($model) as $property) {

				if(array_key_exists($property, $rules[$class] ?? []) === FALSE) {
					$undeclared[] = $class.'::'.$property.' ('.$model->getPropertyType($property).')';
				}

			}

		}

		$this->assertEquals([], $undeclared, count($undeclared).' colonne(s) sans règle d\'anonymisation, à déclarer dans AnonymizeSetting::RULES, ou dans le Data.o.php du package fermé : '.implode(', ', $undeclared));

	}

	public function testEveryRuleHasColumn(): void {

		$models = $this->getModels();
		$rulesAll = AnonymizeLib::getRules();
		$stale = [];

		foreach($rulesAll as $class => $rules) {

			if(array_key_exists($class, $models) === FALSE) {
				$stale[] = $class.' (module disparu)';
				continue;
			}

			$properties = $models[$class]->getProperties();

			foreach(array_keys($rules) as $property) {

				if(in_array($property, $properties) === FALSE) {
					$stale[] = $class.'::'.$property;
				}

			}

		}

		foreach(array_keys(AnonymizeLib::getModulesTruncate()) as $class) {

			if(array_key_exists($class, $models) === FALSE) {
				$stale[] = $class.' (module vidé disparu)';
			}

			if(array_key_exists($class, $rulesAll)) {
				$stale[] = $class.' (vidé et pourtant déclaré colonne par colonne)';
			}

		}

		$reference = AnonymizeLib::getReference();

		if($reference !== []) {

			[$referenceClass, $referenceProperty] = $reference;

			if(
				array_key_exists($referenceClass, $models) === FALSE or
				in_array($referenceProperty, $models[$referenceClass]->getProperties()) === FALSE
			) {
				$stale[] = $referenceClass.'::'.$referenceProperty.' (référence de REFERENCE disparue)';
			}

		}

		foreach(AnonymizeSetting::FAKE_EMAIL_OF as $class => [$property, $classOf]) {

			if(
				array_key_exists($class, $models) === FALSE or
				in_array($property, $models[$class]->getProperties()) === FALSE or
				array_key_exists($classOf, $models) === FALSE
			) {
				$stale[] = $class.'::'.$property.' (adresse fictive empruntée à un module ou par une propriété disparus)';
			}

		}

		$this->assertEquals([], $stale, 'Règles périmées, la colonne a disparu : '.implode(', ', $stale));

	}

	public function testRulesAreWellFormed(): void {

		$malformed = [];

		foreach(AnonymizeLib::getRules() as $class => $rules) {

			foreach($rules as $property => $rule) {

				$name = $class.'::'.$property;

				if(in_array($rule[0] ?? NULL, self::RULES, TRUE) === FALSE) {
					$malformed[] = $name.' (règle inconnue)';
				} else if(trim($rule[1] ?? '') === '') {
					$malformed[] = $name.' (raison absente)';
				} else if(in_array($rule[0], AnonymizeSetting::RULES_LABELLED) and trim($rule[2] ?? '') === '') {
					$malformed[] = $name.' ('.$rule[0].' sans libellé)';
				} else if($rule[0] === AnonymizeSetting::KEEP and count($rule) > 2) {
					if(
						count($rule) !== 3 or
						is_array($rule[2]) === FALSE or
						$rule[2] === [] or
						array_diff($rule[2], array_keys(AnonymizeLib::RESIDUES)) !== []
					) {
						$malformed[] = $name.' (motifs acceptés attendus en liste de RESIDUE_*)';
					}
				} else if(in_array($rule[0], AnonymizeSetting::RULES_LABELLED) === FALSE and count($rule) !== 2) {
					$malformed[] = $name.' ('.$rule[0].' ne prend pas de libellé)';
				}

			}

		}

		foreach(AnonymizeLib::getModulesTruncate() as $class => $truncate) {

			if(in_array($truncate[0] ?? NULL, self::TRUNCATES, TRUE) === FALSE) {
				$malformed[] = $class.' (portée de vidage inconnue)';
			} else if(trim($truncate[1] ?? '') === '') {
				$malformed[] = $class.' (vidé sans raison)';
			} else if(count($truncate) > 2 and (is_array($truncate[2]) === FALSE or $truncate[2] === [])) {
				$malformed[] = $class.' (types de média attendus en liste)';
			}

		}

		$this->assertEquals([], $malformed, 'Règles mal formées : '.implode(', ', $malformed));

	}

	/**
	 * Chaque colonne qui désigne un fichier est en `FAKE_HASH`, et chaque type de média est revendiqué :
	 * par la règle de sa colonne, par la règle d'une colonne qui en cite les fichiers, par un module
	 * vidé, ou par `MEDIA_WITHOUT_RULE`. À l'inverse, une règle `FAKE_HASH` nomme un type qui existe,
	 * et la colonne désignée de ce type quand il en a une.
	 *
	 * Le modèle est `base/structure/test/DuplicateSentinel.t.php` (`testMedia()`), qui dérive de la
	 * même déclaration les fichiers qu'une copie de structure ne doit pas partager.
	 */
	public function testFilesAreFakeHash(): void {

		$types = \media\MediaSetting::$types + \media\MediaLib::getObserverTypes();
		$rules = AnonymizeLib::getRules();
		$modulesTruncate = AnonymizeLib::getModulesTruncate();

		$claimed = array_keys(AnonymizeSetting::MEDIA_WITHOUT_RULE);
		$wrong = [];

		[$mediaClass, $mediaProperty] = ['media\\Media', 'hash'];

		if(($rules[$mediaClass][$mediaProperty][0] ?? NULL) !== AnonymizeSetting::FAKE_HASH or ($rules[$mediaClass][$mediaProperty][2] ?? NULL) !== AnonymizeSetting::FAKE_HASH_ALL) {
			$wrong[] = $mediaClass.'::'.$mediaProperty.' (attendu en FAKE_HASH, libellé FAKE_HASH_ALL)';
		}

		foreach($modulesTruncate as $class => $truncate) {
			$claimed = array_merge($claimed, $truncate[2] ?? []);
		}

		foreach($rules as $class => $properties) {

			foreach($properties as $property => $rule) {

				if($rule[0] !== AnonymizeSetting::FAKE_HASH or $class === $mediaClass) {
					continue;
				}

				$type = $rule[2] ?? NULL;

				if(array_key_exists($type, $types) === FALSE) {
					$wrong[] = $class.'::'.$property.' (type de média inconnu : '.$type.')';
					continue;
				}

				$claimed[] = $type;

			}

		}

		foreach($types as $type => $setting) {

			$element = $setting['element'] ?? NULL;
			$field = $setting['field'] ?? NULL;

			if($element === NULL or $field === NULL) {

				if(in_array($type, $claimed) === FALSE) {
					$wrong[] = $type.' (type sans colonne désignée que ni une règle FAKE_HASH, ni un module vidé, ni MEDIA_WITHOUT_RULE ne revendique)';
				}

				continue;

			}

			if(array_key_exists($element, $modulesTruncate)) {
				continue;
			}

			$rule = $rules[$element][$field] ?? [];

			if(($rule[0] ?? NULL) !== AnonymizeSetting::FAKE_HASH or ($rule[2] ?? NULL) !== $type) {
				$wrong[] = $element.'::'.$field.' (fichier '.$type.', attendu en FAKE_HASH avec le libellé '.$type.')';
			}

		}

		foreach(array_keys(AnonymizeSetting::MEDIA_WITHOUT_RULE) as $type) {

			if(array_key_exists($type, $types) === FALSE or isset($types[$type]['element'], $types[$type]['field'])) {
				$wrong[] = $type.' (MEDIA_WITHOUT_RULE : type disparu ou désormais rangé dans une colonne)';
			}

		}

		$this->assertEquals([], $wrong, 'Fichiers mal déclarés : '.implode(', ', $wrong));

	}

	/**
	 * Les lignes des administrateurs se rattachent par une propriété qui existe : sinon la colonne
	 * aurait disparu sans que la déclaration le dise.
	 */
	public function testAdminRowsAreDeclared(): void {

		$models = $this->getModels();
		$wrong = [];

		foreach(AnonymizeSetting::ADMIN_ROWS as $class => $admin) {

			if(array_key_exists($class, $models) === FALSE) {
				$wrong[] = $class.' (module disparu)';
			} else if(in_array($admin[0] ?? NULL, $models[$class]->getProperties(), TRUE) === FALSE) {
				$wrong[] = $class.'::'.($admin[0] ?? '?').' (propriété de rattachement disparue)';
			} else if(trim($admin[1] ?? '') === '') {
				$wrong[] = $class.' (raison absente)';
			}

		}

		$this->assertEquals([], $wrong, 'Comptes administrateurs mal déclarés : '.implode(', ', $wrong));

	}

	/**
	 * Un module qui garde les lignes de la 7 sait les borner : il vit dans une base `structure_<id>`,
	 * ou porte une colonne `structure`.
	 */
	public function testExcept7CanBeBounded(): void {

		$modelsStructure = AnonymizeLib::getModels(TRUE);
		$models = $this->getModels();
		$unbounded = [];

		foreach(AnonymizeLib::getModulesTruncate() as $class => [$truncate]) {

			if(
				$truncate === AnonymizeSetting::TRUNCATE_EXCEPT_7 and
				array_key_exists($class, $models) and
				array_key_exists($class, $modelsStructure) === FALSE and
				in_array('structure', $models[$class]->getProperties()) === FALSE
			) {
				$unbounded[] = $class;
			}

		}

		$this->assertEquals([], $unbounded, 'Modules qui gardent la 7 sans pouvoir la borner (ni base structure_<id>, ni colonne structure) : '.implode(', ', $unbounded));

	}

}
?>
