<?php
namespace taxReturn;

/**
 * Test-sentinelle : chaque contrôle bloquant de la liasse dit ce qui le fonde (R110).
 *
 * Il ne lit que les constantes de `ControlLib`, sans base. Que chaque écart de la liasse soit classé
 * dans `CONTROLS` ne se lit que sur une liasse calculée, donc sur la base d'une structure : ce
 * contrôle vit dans `ControlGap.t.php`, une sentinelle ne lisant que les sources du dépôt.
 *
 * Lancement : dev/test package=taxReturn file=ControlSentinel
 */
class ControlSentinelTest extends \dev\SentinelTest {

	/**
	 * Un bloquant dit ce qui le fonde (audit du 14/10/2026, C6) : un contrôle de la DGFiP, ou une règle du produit.
	 * Sans cette trace, celui qui en ajoute un ne se demande pas lequel des deux il pose, et la page d'aide ne peut
	 * plus dire ce que l'administration rejetterait. Lecture des seules constantes, sans base.
	 */
	public function testEveryBlockingHasItsBasis(): void {

		$blocking = array_keys(array_filter(ControlLib::CONTROLS, fn(string $level) => $level === ControlLib::BLOCKING));
		$basis = array_keys(ControlLib::BLOCKING_BASIS);

		$missing = array_diff($blocking, $basis);
		$this->assertEquals([], array_values($missing), 'bloquants absents de ControlLib::BLOCKING_BASIS, c\'est BLOCKING_BASIS qui se corrige (le contrôle EDI-TDFC qui le fonde, ou NULL pour une règle du produit) : '.implode(', ', $missing));

		$stale = array_diff($basis, $blocking);
		$this->assertEquals([], array_values($stale), 'entrées de BLOCKING_BASIS qui ne sont pas des bloquants de CONTROLS, c\'est BLOCKING_BASIS qui se corrige (retirer ces entrées) : '.implode(', ', $stale));

	}

	/**
	 * La 2143 a sa propre table, ses bloquants n'ayant pas la même base EDI que ceux de la 2139 : chaque bloquant
	 * qu'elle émet, c'est-à-dire chaque bloquant de CONTROLS hors de FORM_2143_WITHOUT, y figure, et rien d'autre.
	 */
	public function testEveryBlocking2143HasItsBasis(): void {

		$blocking = array_keys(array_filter(
			array_diff_key(ControlLib::CONTROLS, ControlLib::FORM_2143_WITHOUT),
			fn(string $level) => $level === ControlLib::BLOCKING
		));
		$basis = array_keys(ControlLib::BLOCKING_BASIS_2143);

		$missing = array_diff($blocking, $basis);
		$this->assertEquals([], array_values($missing), 'bloquants de la 2143 absents de ControlLib::BLOCKING_BASIS_2143, c\'est BLOCKING_BASIS_2143 qui se corrige (NULL tant qu\'aucun volume EDI de la 2143 n\'est lu) : '.implode(', ', $missing));

		$stale = array_diff($basis, $blocking);
		$this->assertEquals([], array_values($stale), 'entrées de BLOCKING_BASIS_2143 qui ne sont pas des bloquants émis par la 2143, c\'est BLOCKING_BASIS_2143 qui se corrige (retirer ces entrées) : '.implode(', ', $stale));

	}

}
?>
