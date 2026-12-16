<?php
namespace editor;
/**
 * Le formateur de la lecture. Sous un hôte déclaré par `\Lime::setSessionHosts()`, le contenu enregistré passe le
 * filtre de `XmlLib::filterReador()` avant d'être converti : cet hôte sert sous une même origine les comptes et les
 * contenus de tous les producteurs. Un `style` n'y garde que les propriétés de `XmlLib::READOR_STYLE`, ce qui retire
 * encore une part de la mise en forme collée d'ailleurs (bordures, retraits intérieurs, valeurs négatives) : sous les
 * autres hôtes, un contenu garde le rendu que sa structure a toujours vu, et l'extension du filtre y est une décision à
 * part (2026-10-26).
 */
class ReadorFormatterUi extends FormatterUi {

	protected string $for = 'reador';

	#[\Override]
	public function parseXml(string $value): void {

		parent::parseXml($value);

		if(\Lime::isSessionHost(\Lime::getServerName())) {
			XmlLib::filterReador($this->dom);
		}

	}

}
?>