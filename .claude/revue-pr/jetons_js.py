"""Les jetons d'un fichier JavaScript et ce qu'il appelle, lus sans l'exécuter (lot 7b du chantier open-source).

Le pendant de `fonctions.php` pour le JavaScript, en Python et sans dépendance : aucun analyseur à installer,
aucun moteur JavaScript lancé sur le code reçu. Le découpage suit la grammaire assez pour ne jamais prendre une
chaine, un gabarit, un commentaire ou une expression régulière pour du code ; il ne construit pas d'arbre.

`analyser(source, lignes)` rend un dictionnaire :
- `globaux` : [(nom, ligne)], chaque nom de variable, appelé ou seulement lu, que le fichier ne déclare pas ;
- `nus` : [(nom, ligne, suivant)], chaque nom de variable, déclaré ou non, avec le jeton qui le suit ;
- `membres` : [(nom, ligne, objet)], chaque nom lu après `.` ou `?.`, avec le nom écrit juste devant (`document`
  pour `document.cookie`), None si c'est une expression ;
- `crochets` : [(objet, clé | None, ligne)], chaque `objet[…]`, avec la clé quand c'est une chaine seule ;
- `chaines` : [(nom, chaine, ligne)], chaque appel dont le premier argument commence par une chaine ;
- `calcules` : [ligne], chaque appel par nom calculé, `x[…](` ;
- `rappels` : [(nom, ligne, sorte)], la sorte du premier argument de `setTimeout` et `setInterval` (`sorteRappel()`) ;
- `imports` : [(source | None, ligne)], la source d'un `import … from '…'`, None pour un `import(…)` dynamique ;
- `adresses` : [(texte, ligne)], chaque chaine ou gabarit qui porte une adresse absolue (`https://`, `//hôte`) ;
- `declarees` : les noms que le fichier déclare (fonction, classe, variable, paramètre, import), sur tout le
  fichier, et `hautes` ceux qu'il déclare à son premier niveau (`declarationsHautes()`) ;
- `erreur` : None, ou ce qui n'a pas pu se lire.
`lignes` borne les listes aux lignes nommées (celles qu'un patch ajoute), None les prend toutes.
"""

import re

MOTS = {
	'await', 'break', 'case', 'catch', 'class', 'const', 'continue', 'debugger', 'default', 'delete', 'do', 'else',
	'export', 'extends', 'false', 'finally', 'for', 'function', 'if', 'import', 'in', 'instanceof', 'let', 'new',
	'null', 'of', 'return', 'static', 'super', 'switch', 'this', 'throw', 'true', 'try', 'typeof', 'var', 'void',
	'while', 'with', 'yield', 'async', 'get', 'set', 'as', 'from',
}

# Après ces jetons, une barre ouvre une expression régulière ; après les autres (un nom, un nombre, `)`, `]`,
# `}`), c'est une division. `}` est ambigu en JavaScript et se lit en division : une expression régulière prise
# pour une division se relit comme du code, ce qui ajoute des noms au jugement sans en cacher aucun.
AVANT_REGEX = {'(', ',', '=', ':', '[', '!', '&', '|', '?', '{', ';', '+', '-', '*', '%', '<', '>', '~', '^',
	'=>', '==', '===', '!=', '!==', '&&', '||', '??', '+=', '-=', '*=', '/=', '<=', '>=', 'return', 'typeof',
	'case', 'do', 'else', 'in', 'of', 'new', 'delete', 'void', 'throw', 'yield', 'await', None}

PONCTUATIONS = sorted([
	'>>>=', '...', '===', '!==', '**=', '<<=', '>>=', '>>>', '&&=', '||=', '??=', '=>', '==', '!=', '<=', '>=',
	'&&', '||', '??', '?.', '++', '--', '+=', '-=', '*=', '/=', '%=', '&=', '|=', '^=', '**', '<<', '>>',
], key=len, reverse=True)

# `\w` est celui d'Unicode : ni les espaces ni les séparateurs de ligne n'entrent dans un nom.
NOM = re.compile(r'(?:[^\W\d]|\$)(?:\w|\$)*')
NOMBRE = re.compile(r'(0[xXoObB][0-9a-fA-F_]+|(\d[\d_]*)?\.?\d[\d_]*([eE][+-]?\d+)?)n?')
ADRESSE = re.compile(r'(https?:)?//[A-Za-z0-9-]+\.[A-Za-z]')


class ErreurJs(Exception):
	pass


def jetons(source):
	"""[(sorte, texte, ligne)], sorte parmi 'nom', 'nombre', 'chaine', 'gabarit', 'regex', 'ponct'."""

	# Un patch compte ses lignes par `\n`. Un autre saut de ligne de JavaScript (`\r` seul, U+2028, U+2029)
	# fermerait un commentaire sans changer de ligne pour le patch : le fichier ne se lit pas.
	source = source.replace('\r\n', '\n')
	autre = re.search('[\r\u2028\u2029]', source)
	if autre is not None:
		raise ErreurJs('saut de ligne autre que \\n, ligne '+str(source.count('\n', 0, autre.start()) + 1))

	sortie = []
	position = 0
	ligne = 1
	# Les accolades ouvertes dans un gabarit, une pile par `${` : celle qui revient à zéro rouvre le gabarit.
	gabarits = []
	n = len(source)

	def precedent():
		if sortie == []:
			return None
		sorte, texte, _ = sortie[-1]
		# `x.in`, `x.return` : un mot-clé lu après un point est un membre, donc une valeur.
		if sorte == 'nom' and len(sortie) > 1 and sortie[-2][1] in ('.', '?.'):
			return 'valeur'
		return texte if sorte in ('ponct', 'nom') else 'valeur'

	def lireGabarit(debut, ligneDebut):
		"""Lit un gabarit depuis `debut` (juste après ` ou }) jusqu'à ` ou ${ ; rend (fin, ouvert)."""
		i = debut
		while i < n:
			c = source[i]
			if c == '\\':
				i += 2
			elif c == '`':
				return i + 1, False
			elif c == '$' and i + 1 < n and source[i + 1] == '{':
				return i + 2, True
			else:
				i += 1
		raise ErreurJs('gabarit non fermé, ouvert ligne '+str(ligneDebut))

	while position < n:

		c = source[position]

		if c == '\n':
			ligne += 1
			position += 1
		elif c.isspace() or c == '\ufeff':
			position += 1
		elif source.startswith('//', position):
			fin = source.find('\n', position)
			position = n if fin == -1 else fin
		elif source.startswith('/*', position):
			fin = source.find('*/', position + 2)
			if fin == -1:
				raise ErreurJs('commentaire non fermé, ouvert ligne '+str(ligne))
			ligne += source.count('\n', position, fin)
			position = fin + 2
		elif c in '\'"':
			i = position + 1
			while i < n and source[i] != c:
				if source[i] == '\n':
					raise ErreurJs('chaine non fermée ligne '+str(ligne))
				i += 2 if source[i] == '\\' else 1
			sortie.append(('chaine', source[position + 1:i], ligne))
			# Une chaine continuée par `\` en fin de ligne s'étend sur la suivante.
			ligne += source.count('\n', position, i)
			position = i + 1
		elif c == '`':
			fin, ouvert = lireGabarit(position + 1, ligne)
			sortie.append(('gabarit', source[position + 1:fin - (2 if ouvert else 1)], ligne))
			ligne += source.count('\n', position, fin)
			position = fin
			if ouvert:
				gabarits.append(0)
		elif c == '}' and gabarits and gabarits[-1] == 0:
			gabarits.pop()
			fin, ouvert = lireGabarit(position + 1, ligne)
			sortie.append(('gabarit', source[position + 1:fin - (2 if ouvert else 1)], ligne))
			ligne += source.count('\n', position, fin)
			position = fin
			if ouvert:
				gabarits.append(0)
		elif c == '/' and precedent() in AVANT_REGEX:
			i = position + 1
			classe = False
			while i < n and (source[i] != '/' or classe):
				if source[i] == '\n':
					raise ErreurJs('expression régulière non fermée ligne '+str(ligne))
				if source[i] == '\\':
					i += 1
				elif source[i] == '[':
					classe = True
				elif source[i] == ']':
					classe = False
				i += 1
			i += 1
			while i < n and source[i].isalpha():
				i += 1
			sortie.append(('regex', source[position:i], ligne))
			position = i
		elif NOM.match(source, position):
			texte = NOM.match(source, position).group(0)
			sortie.append(('nom', texte, ligne))
			position += len(texte)
		elif c.isdigit() or (c == '.' and position + 1 < n and source[position + 1].isdigit()):
			texte = NOMBRE.match(source, position).group(0)
			sortie.append(('nombre', texte, ligne))
			position += len(texte)
		else:
			texte = next((p for p in PONCTUATIONS if source.startswith(p, position)), c)
			if gabarits and texte == '{':
				gabarits[-1] += 1
			elif gabarits and texte == '}':
				gabarits[-1] -= 1
			sortie.append(('ponct', texte, ligne))
			position += len(texte)

	return sortie


def fermante(liste, i):
	"""La position de la parenthèse, du crochet ou de l'accolade qui ferme celle de `i`."""

	ouvrante = liste[i][1]
	paire = {'(': ')', '[': ']', '{': '}'}[ouvrante]
	profondeur = 0

	for j in range(i, len(liste)):
		if liste[j][0] == 'ponct' and liste[j][1] == ouvrante:
			profondeur += 1
		elif liste[j][0] == 'ponct' and liste[j][1] == paire:
			profondeur -= 1
			if profondeur == 0:
				return j

	return len(liste) - 1


def declarateurs(liste, i):
	"""Les noms d'un `const a = …, { b, c } = …, d;` dont le premier déclarateur est à `i` : chaque nom qui
	ouvre un déclarateur, au début ou après une virgule hors de toute parenthèse, et ceux d'une déstructuration."""

	noms = set()
	profondeur = 0
	debut = True

	while i < len(liste):

		sorte, texte, _ = liste[i]

		if profondeur == 0 and (texte == ';' or texte in ('of', 'in')):
			break

		if debut and texte in ('{', '['):
			# `{ a: b = defaut, c }` déclare b et c : la clé précède `:`, la valeur par défaut suit `=`.
			fin = fermante(liste, i)
			noms |= {
				liste[j][1] for j in range(i + 1, fin)
				if liste[j][0] == 'nom' and liste[j][1] not in MOTS and liste[j - 1][1] in ('{', '[', ',', ':', '...') and liste[j + 1][1] in (',', '}', ']', '=')
			}
			i = fin + 1
			debut = False
			continue

		if debut and sorte == 'nom':
			noms.add(texte)

		debut = (profondeur == 0 and texte == ',')

		if texte in ('(', '[', '{'):
			profondeur += 1
		elif texte in (')', ']', '}'):
			profondeur -= 1
			if profondeur < 0:
				break

		i += 1

	return noms


def declarations(liste):
	"""Les noms que déclarent les jetons : après function, class, const, let, var, catch, dans les paramètres
	d'une fonction, d'une méthode ou d'une flèche, et dans un import. Une déclaration en trop ne fait qu'ôter un
	nom local du contrôle des globaux : le compte est large exprès."""

	noms = set()

	for i, (sorte, texte, _) in enumerate(liste):

		suivant = liste[i + 1] if i + 1 < len(liste) else (None, None, None)

		if sorte == 'nom' and texte in ('function', 'class'):
			# `function* nom` : le nom d'un générateur suit l'étoile.
			nom = liste[i + 2] if suivant[1] == '*' and i + 2 < len(liste) else suivant
			if nom[0] == 'nom':
				noms.add(nom[1])
		elif sorte == 'nom' and texte in ('const', 'let', 'var'):
			noms |= declarateurs(liste, i + 1)
		elif sorte == 'ponct' and texte == '(':
			fin = fermante(liste, i)
			apres = liste[fin + 1][1] if fin + 1 < len(liste) else None
			avant = liste[i - 1][1] if i > 0 else None
			if apres in ('=>', '{') or avant == 'catch':
				noms |= {t for s, t, _ in liste[i + 1:fin] if s == 'nom' and t not in MOTS}
		elif sorte == 'nom' and suivant[1] == '=>' and texte not in MOTS:
			noms.add(texte)
		elif sorte == 'nom' and texte == 'import' and suivant[1] != '(':
			# `import a, { b as c } from '…'` déclare a et c ; b est le nom chez l'autre module, et ne se lit pas
			# ici.
			j = i + 1
			while j < len(liste) and liste[j][1] != 'from' and liste[j][0] != 'chaine':
				exporte = (j + 1 < len(liste) and liste[j + 1][1] == 'as')
				if liste[j][0] == 'nom' and liste[j][1] not in MOTS and exporte is False:
					noms.add(liste[j][1])
				j += 1

	return noms - MOTS


def declarationsHautes(liste):
	"""Les noms que le fichier déclare à son premier niveau, hors de toute accolade : ceux qu'un autre fichier
	peut appeler (`class Ajax`, `function qs`). Un nom local n'en est pas, sinon un paramètre nommé `open`
	quelque part permettrait `open()` partout."""

	noms = set()
	profondeur = 0

	for i, (sorte, texte, _) in enumerate(liste):

		suivant = liste[i + 1] if i + 1 < len(liste) else (None, None, None)

		if sorte == 'ponct' and texte in ('{', '(', '['):
			profondeur += 1
		elif sorte == 'ponct' and texte in ('}', ')', ']'):
			profondeur -= 1
		elif profondeur == 0 and sorte == 'nom' and texte in ('function', 'class'):
			nom = liste[i + 2] if suivant[1] == '*' and i + 2 < len(liste) else suivant
			if nom[0] == 'nom':
				noms.add(nom[1])
		elif profondeur == 0 and sorte == 'nom' and texte in ('const', 'let', 'var'):
			noms |= declarateurs(liste, i + 1)

	return noms - MOTS


def sorteRappel(liste, i):
	"""La sorte du premier argument de l'appel dont `(` est à `i` : "closure" pour `function` ou une flèche,
	"reference" pour un nom ou `this.nom`, dont la valeur ne se voit pas ici, "autre" sinon."""

	premier = liste[i + 1] if i + 1 < len(liste) else (None, None, None)

	if premier[1] in ('function', 'async'):
		return 'closure'

	if premier[1] == '(' and fermante(liste, i + 1) + 1 < len(liste) and liste[fermante(liste, i + 1) + 1][1] == '=>':
		return 'closure'

	if premier[0] == 'nom' and premier[1] not in MOTS and i + 2 < len(liste) and liste[i + 2][1] == '=>':
		return 'closure'

	j = i + 1
	while j + 1 < len(liste) and liste[j][0] == 'nom' and (liste[j][1] not in MOTS or liste[j][1] == 'this') and liste[j + 1][1] == '.':
		j += 2
	if j + 1 < len(liste) and liste[j][0] == 'nom' and liste[j][1] not in MOTS and liste[j + 1][1] in (',', ')'):
		return 'reference'

	return 'autre'


def estCle(liste, i):
	"""Le nom de `i` ne désigne pas une variable : un membre (`x.nom`), une clé d'objet (`{ nom: … }`), une
	méthode ou un accesseur défini (`nom() {`, `get nom()`)."""

	avant = liste[i - 1][1] if i > 0 else None
	suivant = liste[i + 1][1] if i + 1 < len(liste) else None

	if avant in ('.', '?.', 'function', 'class', 'get', 'set', 'static', 'async'):
		return True

	if suivant == ':' and avant in ('{', ','):
		return True

	if suivant == '(':
		fin = fermante(liste, i + 1)
		if fin + 1 < len(liste) and liste[fin + 1][1] == '{' and avant != 'new':
			return True

	return False


def estLibre(liste, i, declarees):
	"""Le nom de `i` désigne une variable que le fichier ne déclare pas, qu'elle soit appelée ou seulement lue :
	`const f = fetch; f()` appelle fetch par f, et c'est la lecture de fetch qui se voit. Un champ de classe
	(`nom = …;` en tête d'instruction) n'est pas lu et ne compte pas."""

	texte = liste[i][1]
	avant = liste[i - 1][1] if i > 0 else None
	suivant = liste[i + 1][1] if i + 1 < len(liste) else None

	if texte in MOTS or texte in declarees or estCle(liste, i):
		return False

	return not (suivant in ('=', ';') and avant in ('{', ';', '}', None))


def analyser(source, lignes=None):

	resultat = {'globaux': [], 'nus': [], 'membres': [], 'crochets': [], 'chaines': [], 'calcules': [], 'rappels': [], 'imports': [], 'adresses': [], 'declarees': set(), 'hautes': set(), 'erreur': None}

	try:
		liste = jetons(source)
	except ErreurJs as erreur:
		resultat['erreur'] = str(erreur)
		return resultat

	declarees = declarations(liste)
	resultat['declarees'] = declarees
	resultat['hautes'] = declarationsHautes(liste)
	retenues = None if lignes is None else set(lignes)
	rien = (None, None, None)

	for i, (sorte, texte, ligne) in enumerate(liste):

		if retenues is not None and ligne not in retenues:
			continue

		avant = liste[i - 1] if i > 0 else rien
		suivant = liste[i + 1] if i + 1 < len(liste) else rien
		appele = (suivant[1] in ('(', '?.') or suivant[0] == 'gabarit')

		if sorte == 'nom' and avant[1] in ('.', '?.'):
			objet = liste[i - 2] if i > 1 else rien
			resultat['membres'].append((texte, ligne, objet[1] if objet[0] == 'nom' else None))
		elif sorte == 'nom' and texte == 'import' and suivant[1] == '(':
			resultat['imports'].append((None, ligne))
		elif sorte == 'nom' and texte == 'from' and suivant[0] == 'chaine':
			resultat['imports'].append((suivant[1], ligne))

		if sorte == 'nom' and texte not in MOTS and estCle(liste, i) is False:
			resultat['nus'].append((texte, ligne, suivant[1]))
			if estLibre(liste, i, declarees):
				resultat['globaux'].append((texte, ligne))

		if sorte == 'ponct' and texte == '[' and avant[0] == 'nom':
			cle = liste[i + 1] if i + 1 < len(liste) else rien
			fermee = (i + 2 < len(liste) and liste[i + 2][1] == ']')
			resultat['crochets'].append((avant[1], cle[1] if cle[0] == 'chaine' and fermee else None, ligne))

		if sorte == 'ponct' and texte == ']' and appele:
			resultat['calcules'].append(ligne)

		if sorte == 'nom' and suivant[1] == '(' and i + 2 < len(liste) and liste[i + 2][0] == 'chaine':
			resultat['chaines'].append((texte, liste[i + 2][1], ligne))

		if sorte in ('chaine', 'gabarit') and ADRESSE.search(texte) and avant[1] != 'from':
			resultat['adresses'].append((texte[:80], ligne))

		if sorte == 'nom' and texte in ('setTimeout', 'setInterval') and suivant[1] == '(':
			resultat['rappels'].append((texte, ligne, sorteRappel(liste, i + 1)))

	return resultat
