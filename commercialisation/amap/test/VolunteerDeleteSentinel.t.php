<?php
namespace amap;

/**
 * `VolunteerLib::deleteByDuty()` supprime par condition (`Volunteer::model()->whereDuty()->delete()`)
 * au lieu de lire puis de boucler sur `self::delete()`, parce qu'une lecture faite derrière les
 * verrous du report ne verrait pas une inscription née pendant l'attente (instantané REPEATABLE READ,
 * cf. la raison écrite sur la méthode).
 *
 * Ce raccourci ne perd rien tant que `VolunteerLib` ne surcharge pas `delete()` : le jour où
 * quelqu'un y pose une règle de module, la suppression de masse l'ignorera en silence, et personne
 * n'aura de raison d'ouvrir `deleteByDuty()`. D'où cette sentinelle, qui déclare pour chaque méthode
 * d'écriture du CRUD engendré si `VolunteerLib` la reprend, et pourquoi.
 *
 * Elle compare dans les deux sens : la surcharge apparue sans déclaration, et la déclaration devenue
 * fausse parce que la surcharge a disparu ou que la méthode a quitté le CRUD.
 *
 * Elle tient depuis le lot F3 un second inventaire, de la même nature : l'annonce d'un désistement
 * (`VolunteerLib::notifyWithdrawal()`) est la conséquence d'un geste et non une règle du module, donc
 * elle s'appelle depuis le geste qui libère un poste tenu, une fois sa transaction validée, jamais
 * depuis une écriture de `VolunteerLib` : le gestionnaire `doDelete()` de `page/volunteer.p.php` pour
 * l'adhérent qui se désiste, `CustomerLib::retire()` pour celui que le bureau sort de l'AMAP. Posée
 * dans une écriture du Lib, elle partirait aussi pour un report du bureau, qui n'est pas un
 * désistement, et pour une fusion de fiches, qui écrit sous transaction ouverte. Retirée de la page,
 * le désistement d'un adhérent ne préviendrait plus le collectif, et rien d'autre ne le dirait.
 *
 * Lancement : dev/test package=amap file=VolunteerDeleteSentinel
 */
class VolunteerDeleteSentinelTest extends \Test {

	/**
	 * Les méthodes d'écriture de `VolunteerCrud`, et ce que `VolunteerLib` en fait.
	 *
	 * TRUE = surchargée, donc elle porte une règle du module et toute écriture doit y passer.
	 * FALSE = non surchargée, donc l'écriture nue, et une suppression par condition l'égale.
	 */
	const OVERRIDDEN = [
		'create' => [TRUE, 'le verrou de la ligne du poste et le plafond de places'],
		'update' => [FALSE, 'une inscription ne se modifie pas, elle se prend ou se rend'],
		'updateCollection' => [FALSE, 'aucun écran n\'écrit un lot d\'inscriptions'],
		'delete' => [FALSE, 'l\'écriture nue, ce qui autorise la suppression par condition de deleteByDuty()'],
	];

	/**
	 * Les verbes par lesquels le générateur nomme une écriture (`ModuleCrud`, `framework/core/Module.php`).
	 *
	 * La liste des méthodes se dérive d'eux et n'est écrite nulle part : une déclaration qui servirait
	 * de filtre à la dérivation rendrait la sentinelle aveugle à la méthode qu'elle n'aurait pas vue,
	 * c'est-à-dire exactement au cas contre lequel elle existe.
	 */
	const WRITE_PREFIXES = ['create', 'update', 'delete', 'insert', 'upsert', 'duplicate'];

	public function testEveryWriteMethodIsDeclared(): void {

		$found = self::getWriteMethods();

		$this->assertTrue($found !== [], 'la dérivation par verbe ne trouve plus aucune écriture sur VolunteerCrud');

		$declared = array_keys(self::OVERRIDDEN);

		$missing = array_diff($found, $declared);
		$stale = array_diff($declared, $found);

		$this->assertEquals([], array_values($missing), 'méthodes d\'écriture de VolunteerCrud sans déclaration dans OVERRIDDEN : '.implode(', ', $missing));
		$this->assertEquals([], array_values($stale), 'méthodes déclarées dans OVERRIDDEN que VolunteerCrud ne porte plus : '.implode(', ', $stale));

	}

	/** Ce que `VolunteerCrud` déclare lui-même et qui écrit, dérivé du code par `WRITE_PREFIXES`. */
	private static function getWriteMethods(): array {

		$found = [];

		foreach(get_class_methods(VolunteerCrud::class) as $method) {

			if(new \ReflectionMethod(VolunteerCrud::class, $method)->getDeclaringClass()->getName() !== VolunteerCrud::class) {
				continue;
			}

			foreach(self::WRITE_PREFIXES as $prefix) {

				if(str_starts_with($method, $prefix)) {
					$found[] = $method;
					break;
				}

			}

		}

		sort($found);

		return $found;

	}

	/**
	 * Le contrat laissé à celui qui écrira une règle de module sur une inscription : la déclaration
	 * dit ce que `deleteByDuty()` suppose, et sa ligne échoue avant que la suppression de masse ne
	 * commence à ignorer cette règle.
	 */
	public function testOverridesMatchTheDeclaration(): void {

		$unexpected = [];
		$absent = [];

		foreach(self::OVERRIDDEN as $method => [$overridden, $reason]) {

			$isOverridden = (new \ReflectionMethod(VolunteerLib::class, $method)->getDeclaringClass()->getName() === VolunteerLib::class);

			if($isOverridden and $overridden === FALSE) {
				$unexpected[] = $method.' ('.$reason.')';
			}

			if($isOverridden === FALSE and $overridden === TRUE) {
				$absent[] = $method.' ('.$reason.')';
			}

		}

		$this->assertEquals([], $unexpected, 'VolunteerLib surcharge une méthode d\'écriture déclarée nue : la règle qui y est posée échappe à toute écriture que le Lib fait hors du CRUD, et pour delete() c\'est la suppression par condition de deleteByDuty() : '.implode(', ', $unexpected));
		$this->assertEquals([], $absent, 'surcharges déclarées que VolunteerLib ne porte plus, déclaration à corriger : '.implode(', ', $absent));

	}

	/**
	 * L'annonce d'un désistement s'appelle depuis le geste qui libère un poste tenu, une fois sa
	 * transaction validée, jamais depuis une écriture de `VolunteerLib`.
	 *
	 * Les deux sens comptent autant l'un que l'autre : une écriture du Lib qui se met à annoncer
	 * déborde sur deux gestes qui ne sont pas des désistements, et la page qui cesse d'annoncer laisse
	 * le collectif sans nouvelle du désistement d'un adhérent sans qu'aucun écran ne change.
	 */
	public function testTheWithdrawalIsAnnouncedByThePageAlone(): void {

		$announcing = self::getAnnouncingMethods();

		$this->assertEquals([], $announcing, 'écritures de VolunteerLib qui annoncent un désistement, quand seul le geste de la page en est un : '.implode(', ', $announcing));

		$page = file_get_contents(\Package::getFileFromUri('amap/volunteer', 'page'));

		$this->assertTrue(str_contains($page, 'VolunteerLib::notifyWithdrawal('), 'page/volunteer.p.php n\'annonce plus le désistement : plus aucun chemin du produit ne prévient le bureau ni le collectif');

	}

	/**
	 * Les méthodes de `VolunteerLib` qui appellent l'annonce, dérivées du corps de chacune.
	 *
	 * La lecture part de `ReflectionMethod` et non d'un `grep` sur le fichier : c'est elle qui sait où
	 * commence et où finit chaque méthode, donc quelle méthode nommer dans le message.
	 */
	private static function getAnnouncingMethods(): array {

		$found = [];

		foreach(get_class_methods(VolunteerLib::class) as $method) {

			$reflection = new \ReflectionMethod(VolunteerLib::class, $method);

			if(
				$reflection->getDeclaringClass()->getName() !== VolunteerLib::class or
				$method === 'notifyWithdrawal'
			) {
				continue;
			}

			$lines = array_slice(
				file($reflection->getFileName()),
				$reflection->getStartLine() - 1,
				$reflection->getEndLine() - $reflection->getStartLine() + 1
			);

			if(str_contains(implode('', $lines), 'notifyWithdrawal(')) {
				$found[] = $method;
			}

		}

		sort($found);

		return $found;

	}

}
?>
