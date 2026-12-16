# Codeur, annexe : le CSS et l'écran

Annexe du skill `codeur` (`SKILL.md` du même dossier), qui dit quand la lire, dans « Les annexes ».

## Avant la première ligne de CSS

- Aucun `!important` nouveau sans justification dans le message de livraison : c'est le symptôme d'une échelle de couches éclatée.
- **Avant la première ligne de CSS, l'index par besoin de la page design system** (« Trouver un
  composant », skill `ui`, section « Trouver avant d'écrire »). Un `util-*` absent de
  `component.css` et `reboot.css` est une invention ; un composant nouveau y entre, avec sa
  présentation sur `Design.u.php`, et `dev/test package=design file=DesignSystemSentinel` reste vert.
  Une feuille de package ne redéfinit jamais un `util-*` ni un `th`.
- Les conventions que l'utilisateur redresse à chaque fois sont listées dans le skill `ui`
  (« Conventions de l'interface ») : les lire avant de livrer un écran, pas après son retour.
