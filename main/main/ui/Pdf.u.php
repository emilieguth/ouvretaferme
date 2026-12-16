<?php
namespace main;

/**
 * Les trois morceaux communs à tous les documents PDF : l'en-tête, le bloc de la
 * structure, le pied de page.
 *
 * Ils vivaient jusqu'ici dans chaque package, redessinés à chaque document : la
 * comptabilité avait le sien (`financialYear\PdfUi::getHeader()`), les relevés de prix un
 * autre, les documents de vente un troisième. Trois en-têtes veut dire trois
 * façons de nommer une ferme et trois emplacements pour la pagination.
 *
 * Ce qui distingue les documents entre eux n'est pas leur habillage mais une
 * seule question : appartiennent-ils à une structure ou non ? Les relevés de prix
 * n'appartient à personne et se passe donc du bloc central comme de l'identité
 * légale au pied ; un bilan appartient à une ferme et les porte tous les deux.
 */
class PdfUi {

	/**
	 * Le format et les marges de la page, en A4 par défaut. `$size` pose un autre format, comme
	 * `portrait` seul pour le ticket de caisse, dont pdf.js règle la largeur au rouleau, et `$name`
	 * nomme la page (`@page plan-print`), qu'un élément choisit par sa propriété `page`. Sans
	 * `$margin`, la règle laisse la marge du navigateur ou du générateur.
	 *
	 * `$margin`, `$size` et `$name` sont des valeurs CSS que le document choisit, jamais une saisie :
	 * elles se posent telles quelles dans la règle.
	 */
	public static function getPage(?string $margin = '1cm', bool $landscape = FALSE, string $size = 'A4', string $name = ''): string {
		return '<style>@page'.($name === '' ? '' : ' '.$name).' { size: '.$size.($landscape ? ' landscape' : '').';'.($margin === NULL ? '' : ' margin: '.$margin.';').' }</style>';
	}

	/**
	 * La marque, en haut à gauche, identique sur tous les documents.
	 *
	 * Le logo en image, trèfle et nom ensemble : le nom y est dessiné dans la police de
	 * la marque, que le texte d'un PDF ne sait pas rendre.
	 */
	public static function getHeader(): string {

		$h = '<div class="pdf-brand">';
			$h .= self::getBrand();
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le logo, trèfle et nom dans leur proportion d'origine, que l'en-tête et le pied posent chacun à sa hauteur.
	 * Le texte alternatif nomme la marque pour qui lit le HTML : l'impression de Chrome ne le porte pas dans le texte
	 * du PDF.
	 */
	public static function getBrand(): string {
		return \Asset::image('main', 'logo.png', ['alt' => s("Ouvretaferme")]);
	}

	/**
	 * Le bloc central : à qui appartient ce document, et lequel est-ce.
	 *
	 * ⚠️ `pdf-structure-heading` et non `-title` : `.pdf-structure-title` est déjà
	 * pris par `accounting/financialYear/static/css/pdf.css`, chargé après celui-ci dans
	 * les documents comptables. Reprendre le nom aurait donné une charte écrasée
	 * dans la moitié des documents, et seulement dans ceux-là.
	 *
	 * Le titre vit ici et non au-dessus : sur un document qui circule, le nom de la
	 * ferme et le nom du document se lisent d'un seul regard, et les séparer oblige
	 * à choisir lequel des deux domine.
	 *
	 * `$meta` porte ce qui date le document : un exercice, une période, un SIRET.
	 * Rien n'est déduit ici, une UI ne calcule pas, elle reçoit.
	 *
	 * ⚠️ Contrat d'échappement, le même dans tout ce fichier : **le titre est du
	 * texte brut** et se fait encoder ici, **la méta est du HTML** et se fait
	 * assembler par l'appelant (`financialYear\PdfUi::getPeriod()` y met un séparateur et
	 * encode lui-même le SIRET). Passer un titre déjà encodé le fait sortir avec ses
	 * entités en toutes lettres.
	 */
	public static function getStructure(\structure\Structure $eStructure, string $title, ?string $meta = NULL): string {

		$h = '<div class="pdf-structure">';

			$h .= self::getLogo($eStructure);

			$h .= '<div class="pdf-structure-name">'.encode($eStructure['legalName'] ?? $eStructure['name'] ?? '').'</div>';
			$h .= '<div class="pdf-structure-heading">'.encode($title).'</div>';

			if($meta !== NULL) {
				$h .= '<div class="pdf-structure-meta">'.$meta.'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le titre d'un document qui n'appartient à aucune structure.
	 *
	 * Il reprend la place laissée libre par le bloc central, à gauche et en grand :
	 * sans ferme à nommer, c'est le document lui-même qui s'annonce.
	 *
	 * Il titre aussi chaque feuille d'un document qui en enchaîne plusieurs, le bloc
	 * de la structure n'étant posé qu'une fois, sur la première.
	 *
	 * Même contrat que `getStructure()` : titre en texte brut, `$lede` en HTML.
	 */
	public static function getTitle(string $title, ?string $lede = NULL): string {

		$h = '<div class="pdf-title-block">';

			$h .= '<div class="pdf-title">'.encode($title).'</div>';

			if($lede !== NULL) {
				$h .= '<p class="pdf-lede">'.$lede.'</p>';
			}

		$h .= '</div>';

		return $h;

	}

	public static function getPagingFooter(): string {

		$h = '<div class="footer-container" style="text-align: center; font-size: 0.25cm; width: 100%;">';
			$h .= '<span class="pageNumber"></span> / <span class="totalPages"></span>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le pied : qui édite, de qui c'est le document, où l'on en est.
	 *
	 * La colonne centrale disparaît quand il n'y a pas de structure — pas d'espace
	 * réservé pour rien, la grille se referme d'elle-même.
	 *
	 * ⚠️ La pagination ne se passe **pas** ici pour les documents comptables : ils
	 * la posent déjà sur chaque page par le `footerTemplate` de Puppeteer
	 * (`financialYear\PdfUi::getFooter()`), et l'écrire une seconde fois dans le flux
	 * donnerait deux numéros de page sur la dernière. Le paramètre ne sert qu'aux
	 * documents qui n'ont pas ce mécanisme. Ne l'utiliser que pour un document dont
	 * on sait qu'il tient sur une page : un numéro écrit dans le flux se répète à
	 * l'identique sur toutes les autres. La pagination juste passe par le gabarit de
	 * pied de Puppeteer, que `\main\PdfLib::build()` accepte depuis son paramètre
	 * `$footer`.
	 *
	 * La grille compte ses colonnes : une colonne vide laisserait un tiers de la
	 * largeur en attente de rien.
	 */
	public static function getFooter(?\structure\Structure $eStructure = NULL, ?string $note = NULL, ?string $page = NULL): string {

		$columns = 1 + ($eStructure === NULL ? 0 : 1) + ($page === NULL ? 0 : 1);

		$h = '<div class="pdf-footer pdf-footer-'.$columns.'">';

			$h .= '<div>';
				$h .= '<div class="pdf-footer-brand">'.self::getBrand().'</div>';
				$h .= $note ?? '';
			$h .= '</div>';

			if($eStructure !== NULL) {

				// Le nom seul : ni adresse ni SIRET. Ils figurent déjà dans le bloc en
				// tête des documents qui doivent les porter, et les répéter en pied
				// obligeait à les sélectionner partout — d'où un « Undefined array key
				// "legalStreet" » sur les pages qui chargent la structure sans son
				// adresse, comme le plan d'assolement.
				$h .= '<div>'.encode($eStructure['legalName'] ?? $eStructure['name'] ?? '').'</div>';

			}

			if($page !== NULL) {
				$h .= '<div class="pdf-footer-page">'.encode($page).'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le document dont le pied tient au bas de chaque page, quelle que soit la hauteur de ce qu'elle porte.
	 *
	 * Le pied posé en `position: fixed` se répète sur chaque page imprimée, au même endroit, mais ne réserve aucune
	 * place : le pied d'un `<tfoot>` se répète lui aussi sur chaque page qu'un tableau traverse, et c'est lui qui
	 * garde au bas de chacune une bande vide de la hauteur du pied, sur laquelle le pied fixe se pose sans rien
	 * recouvrir. Un pied écrit dans `$content` par un document repris ne s'imprime pas (`.pdf-pinned`) : chaque
	 * page porterait deux pieds.
	 *
	 * La pagination reste celle du `footerTemplate` de Puppeteer, sous le pied, dans la marge de la page.
	 */
	public static function getPinned(string $content, string $footer): string {

		$h = '<div class="pdf-pinned-footer">'.$footer.'</div>';

		$h .= '<table class="pdf-pinned table-unstyled">';
			$h .= '<tfoot><tr><td><div class="pdf-pinned-space"></div></td></tr></tfoot>';
			$h .= '<tbody><tr><td>'.$content.'</td></tr></tbody>';
		$h .= '</table>';

		return $h;

	}

	/**
	 * La bande de chiffres qui ouvre un document : ce qu'on retient sans lire.
	 *
	 * `$figures` est une liste de paires [valeur, libellé], ou de triplets
	 * [valeur, libellé, annotation] quand un chiffre a besoin d'une précision.
	 * Trois entrées est le bon compte : deux ne font pas une bande, quatre ne
	 * se retiennent plus, sauf si chacune répond à une colonne du document, comme
	 * les quatre zones d'un relevé.
	 *
	 * La valeur est du HTML (elle sort d'un formateur, `TextUi::money()` ou
	 * `DateUi::numeric()`), le libellé du texte brut, l'annotation du HTML ;
	 * une annotation `NULL` ne s'écrit pas.
	 */
	public static function getFigures(array $figures): string {

		$h = '<div class="pdf-figures">';

			// Le troisième élément se lit par sa clé : une paire n'en a pas, et une déstructuration en trois le réclamerait
			foreach($figures as $figure) {
				$h .= '<div>';
					$h .= '<div class="pdf-figure-value">'.$figure[0].'</div>';
					$h .= '<div class="pdf-figure-label">'.encode($figure[1]).'</div>';
					if(($figure[2] ?? NULL) !== NULL) {
						$h .= '<div class="pdf-figure-annotation">'.$figure[2].'</div>';
					}
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le sommaire d'un document qui enchaîne plusieurs feuilles.
	 *
	 * `$sections` est une liste de paires [titre, libellés], chaque section numérotant
	 * ses libellés. Sans numéro de page : la pagination est posée par le gabarit de
	 * pied de Puppeteer, que le flux du document ne connaît pas.
	 *
	 * Le titre et les libellés sont du texte brut, encodé ici.
	 */
	public static function getToc(array $sections): string {

		$h = '<div class="pdf-toc">';

			foreach($sections as [$title, $labels]) {

				$h .= '<div class="pdf-toc-title">'.encode($title).'</div>';
				$h .= '<ol>';
					foreach($labels as $label) {
						$h .= '<li>'.encode($label).'</li>';
					}
				$h .= '</ol>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le logo de la structure, ou rien.
	 *
	 * ⚠️ L'URL du média est absolue en développement : le navigateur sans tête
	 * charge la page depuis le serveur local, où les logos ne sont pas déposés.
	 * Repris de `financialYear\PdfUi::getHeader()`, qui portait déjà ce contournement.
	 */
	private static function getLogo(\structure\Structure $eStructure): string {

		// `??` et non un accès direct : toutes les pages ne chargent pas la structure
		// avec son logo, et une clé absente lèverait une notice qui, en PDF, s'imprime
		// en toutes lettres au milieu du document.
		if(($eStructure['logo'] ?? NULL) === NULL) {
			return '';
		}

		// Le grand format (512 px de côté au plus) : un logo en largeur s'imprime sur 60 mm (`pdf.css`), et le
		// petit y serait flou. Le cadre et l'ajustement du logo sont ceux de `.pdf-structure-logo`, et non le carré
		// de `StructureUi::getRealLogo()`, qui réduirait un logo en largeur à quelques millimètres de haut.
		$ui = new \media\StructureLogoUi();

		if(LIME_ENV === ENV_DEV) {
			return '<img class="pdf-structure-logo" src="https://media.ouvretaferme.org/'.$ui->getBasenameByHash($eStructure['logo'], 'l').'"/>';
		}

		return '<div class="pdf-structure-logo" style="background-image: url('.$ui->getUrlByElement($eStructure, 'l').')"></div>';

	}

}
?>
