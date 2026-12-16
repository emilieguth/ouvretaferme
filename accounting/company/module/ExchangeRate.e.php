<?php
namespace company;

/**
 * Un taux de référence de l'euro publié par la Banque centrale européenne : le nombre d'unités de la
 * devise pour un euro, un jour ouvré. Une donnée publique, que toute structure connectée lit pour
 * convertir un justificatif en devise, et que seuls la tâche du soir et le script d'historique écrivent.
 */
class ExchangeRate extends ExchangeRateElement {

	public function canRead(): bool {
		return TRUE;
	}

	public function canWrite(): bool {
		return FALSE;
	}

	/**
	 * Les décimales du taux tel que la BCE l'écrit : cinq chiffres significatifs (1.1630, 178.30,
	 * 0.58527), davantage quand elle en publie plus (IDR 20425.83, CYP 0.585274). La colonne ne garde
	 * pas les zéros finaux, d'où le compte des chiffres significatifs plutôt que la valeur stockée seule.
	 */
	public function getDecimals(): int {

		$this->expects(['rate']);

		$stored = rtrim(sprintf('%.6F', $this['rate']), '0');

		return min(6, max(0, 4 - (int)floor(log10($this['rate'])), strlen($stored) - strpos($stored, '.') - 1));

	}

	public static function properties(\PropertyList $l): void {

		// Le schéma ne vérifie que trois caractères ascii : un code ISO 4217 en majuscules seulement, comme le justificatif l'écrit
		$l->property('currency')
			->addAfterCheck('code', fn(string $currency): bool => (preg_match('/^[A-Z]{3}$/', $currency) === 1));

	}

}
?>
