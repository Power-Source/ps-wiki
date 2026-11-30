# PS Wiki – Handbuch

Dieses Handbuch beschreibt die aktuell vorhandenen Funktionen für ClassicPress und WordPress. Die Screenshots stammen aus einer ClassicPress-Testinstallation; Theme, Sprache und Berechtigungen können die Ansicht verändern.

## Für Nutzer

### Wiki lesen und navigieren

Öffne eine Wiki-Seite über das Wiki-Archiv oder einen Link. Über die Reiter gelangst du zur Seite, zur Diskussion und zum Verlauf. Je nach Berechtigung siehst du auch **Bearbeiten** und **Neues Sub-Wiki**.
Der Reiter **Rückverweise** zeigt Seiten, die mit `[[Seitentitel]]` auf die aktuelle Seite verweisen.

![Beispiel einer Wiki-Seite](screenshots/wiki-seite.png)

### Seite bearbeiten

1. Öffne die gewünschte Seite und wähle **Bearbeiten**.
2. Ändere Titel und Inhalt im Editor. Falls verfügbar, kannst du Kategorien und Tags ergänzen.
3. Wähle **Speichern**. Ein vorhandener Entwurf bleibt ein Entwurf; eine veröffentlichte Seite bleibt veröffentlicht.

![Frontend-Editor](screenshots/editor.png)

Ist die Freigabe für Änderungen aktiviert, werden Änderungen an bereits veröffentlichten Seiten zunächst als Vorschlag eingereicht. Du kannst eine kurze Änderungszusammenfassung angeben; die bisherige Seite bleibt bis zur Freigabe unverändert. Kategorien, Tags und andere Metadaten können in diesem Modus nicht mit dem Vorschlag geändert werden.

Wird die Seite zwischenzeitlich geändert oder von jemand anderem bearbeitet, wird das Speichern abgewiesen. Kopiere deine Änderungen gegebenenfalls aus dem Editor, lade die aktuelle Seite neu und übertrage sie erneut.

Ein neues Sub-Wiki erstellst du über **Neues Sub-Wiki**. Ob es sofort veröffentlicht oder zur Prüfung eingereicht wird, hängt von deinen Veröffentlichungsrechten ab.
Du benötigst dafür Bearbeitungsrechte für die übergeordnete Wiki-Seite. Wer eigenständige Wikis ohne übergeordnete Seite erstellen darf, legt die Website-Administration fest.

### Links, Inhaltsverzeichnis und Diskussion

- Mit `[[Seitentitel]]` verlinkst du auf eine veröffentlichte Wiki-Seite; mit `[[Seitentitel|Anzeigetext]]` verwendest du einen abweichenden Linktext. Die automatische Verlinkung muss in den Wiki-Einstellungen aktiviert sein. Nicht gefundene Ziele werden als fehlend markiert.
- Die Wiki-Suche bietet Filter für Kategorien und Schlagwörter. Während der Eingabe zeigt sie passende Titelvorschläge; dafür muss JavaScript aktiviert sein. Die Suche selbst funktioniert auch ohne JavaScript.
- `[ps_wiki_toc]` fügt ein Inhaltsverzeichnis für H2- und H3-Überschriften ein. Die Administration kann es auch automatisch einblenden lassen.
- Über **Diskussion** kannst du vorhandene Kommentare lesen und, sofern Kommentare und deine Berechtigungen es erlauben, selbst kommentieren.

### Verlauf und Benachrichtigungen

Im **Verlauf** kannst du Revisionen ansehen und zwei unterschiedliche Versionen vergleichen. Berechtigte Nutzer können eine frühere Version wiederherstellen.

![Revisionsverlauf](screenshots/verlauf.png)

Wenn für eine öffentliche, nicht passwortgeschützte Wiki-Seite Benachrichtigungen aktiviert sind, kannst du Änderungen abonnieren. Jede Benachrichtigungs-E-Mail enthält einen persönlichen Abmeldelink. Alte, unsignierte Abmeldelinks funktionieren aus Sicherheitsgründen nicht mehr; eine neue Benachrichtigung enthält einen gültigen Link.

## Für Administratoren

### Grundeinstellungen

Öffne **Wikis → Wiki-Einstellungen**. Dort konfigurierst du unter anderem den Wiki-Slug, Listen- oder Grid-Ansicht, Auszugslänge, automatische Verlinkung und Inhaltsverzeichnis sowie Bezeichnung und Reihenfolge der Sub-Wikis. Speichere Änderungen mit **Änderungen speichern**.

![Wiki-Einstellungen](screenshots/einstellungen.png)

Der Screenshot zeigt beispielhafte Einstellungen. Eine Änderung des Slugs verändert Wiki-URLs; prüfe danach bestehende Links.

### Navigation und Suche einrichten

Die folgenden Shortcodes kannst du auf Seiten oder in passenden Widget-Bereichen verwenden:

- `[ps_wiki_tree]`: hierarchischer Seitenbaum mit bis zu 500 veröffentlichten, nicht passwortgeschützten Seiten. Bei größeren Beständen nutze zusätzlich die Suche.
- `[ps_wiki_search]`: Wiki-Suchformular mit Kategorie- und Schlagwortfilter sowie Titelvorschlägen. Das vorhandene Widget **Suche Wikis** verwendet dasselbe Formular.
- `[ps_wiki_backlinks]`: Rückverweise auf die aktuelle Wiki-Seite; mit `[ps_wiki_backlinks id="123"]` auf eine bestimmte Wiki-Seite. Der Reiter **Rückverweise** ist auch ohne Shortcode verfügbar.
- `[ps_wiki_missing]`: fehlende `[[Wiki-Links]]` und die Seiten, auf denen sie vorkommen.

Rückverweise und fehlende Links erkennen die Wiki-Schreibweise `[[Titel]]` und `[[Titel|Text]]`, keine gewöhnlichen HTML-Links. Sie prüfen jeweils 100 Wiki-Seiten pro Abschnitt; auch bei einem leeren Abschnitt kann es auf der nächsten Seite weitere Treffer geben. Die Übersicht fehlender Links wertet pro Abschnitt höchstens 200 verschiedene Ziele aus und weist auf eine unvollständige Auswertung hin. Geschützte und nicht lesbare Seiten werden nicht aufgeführt. Cache-Plugins müssen benutzerspezifische Ausgaben und Leseschutzregeln berücksichtigen.

### WordPress-Blockeditor

Auf WordPress kann die Administration unter **Wikis → Wiki-Einstellungen → Blockeditor und REST-API** die REST-Schnittstelle für Wikis, Kategorien und Schlagwörter und damit den Blockeditor aktivieren. Die Option ist standardmäßig aus. Backend- und REST-Änderungen umgehen den optionalen Frontend-Freigabeworkflow. Unter ClassicPress bleibt die Option ohne Wirkung; der bestehende Editor bleibt erhalten.

### Bearbeitungsrechte

In den Wiki-Einstellungen legst du fest, welche Rollen Wiki-Berechtigungen verwalten dürfen. Auf einer Wiki-Seite kannst du zusätzliche Gruppen zur Bearbeitung zulassen: alle, angemeldete Benutzer, Benutzer mit dem Recht `read` auf der Website oder Benutzer mit Beitragsbearbeitungsrechten. Vergib insbesondere **Jeder** nur bewusst.

Sind keine Gruppen ausgewählt, gilt standardmäßig die Beitragsbearbeitung. Die Auswahl ist keine vollständige Zugriffssperre: Administratoren und Superadministratoren sowie Rollen mit eigenen Wiki-Capabilities können weitere Rechte haben. Sie steuert die **Bearbeitung**, nicht die Sichtbarkeit oder den Leseschutz. Private Inhalte und passwortgeschützte Seiten müssen entsprechend separat geschützt werden.

#### Neue Wiki-Seiten

Eigenständige Wikis ohne übergeordnete Seite können standardmäßig nur Benutzer mit Beitragsbearbeitungsrecht anlegen. Unter **Wikis → Wiki-Einstellungen → Eigenständige Wikis für alle** kann die Administration auch Gästen die Erstellung erlauben. Das ist eine Änderung gegenüber dem bisherigen offenen Verhalten; bestehende Websites können die Option bei Bedarf aktivieren.

![Einstellung für die Erstellung eigenständiger Wikis](screenshots/erstellungsrechte.png)

Für Sub-Wikis gelten die Bearbeitungsrechte der übergeordneten Seite. Beim Speichern werden diese erneut geprüft. Benutzer ohne Veröffentlichungsrecht reichen neue Seiten zur Prüfung ein; das Veröffentlichen dieser neuen Seiten erfolgt weiterhin mit den normalen Veröffentlichungsrechten. Bei einer offenen Erstellung sollten zusätzlich geeignete Maßnahmen gegen Spam eingesetzt werden.

Erstellungs- und Bearbeitungsformulare dürfen nicht öffentlich zwischengespeichert werden. PS Wiki sendet dafür entsprechende Cache-Header; prüfe zusätzlich die Konfiguration von Cache-Plugins und Proxys.

### Änderungen prüfen und freigeben

Aktiviere unter **Wikis → Wiki-Einstellungen** die Option **Änderungen vor Veröffentlichung prüfen**, wenn Frontend-Änderungen an bereits veröffentlichten Wiki-Seiten zunächst geprüft werden sollen. Die Option ist standardmäßig deaktiviert. Backend-Bearbeitungen sind davon nicht betroffen; neue Seiten folgen weiterhin den Veröffentlichungsrechten.

Unter **Wikis → Änderungsvorschläge** öffnen berechtigte Prüfer einen Vorschlag und vergleichen Titel und Inhalt mit der aktuellen Seite. **Freigeben** übernimmt die Änderung, **Ablehnen** verwirft sie. Standardmäßig sind dafür Veröffentlichungsrechte und Bearbeitungsrechte für die jeweilige Seite erforderlich. Das Veröffentlichungsrecht wird bei Bedarf aus dem entsprechenden Beitragsrecht abgeleitet.

Die Administration kann stattdessen **Eigenes Recht für Wiki-Freigaben** aktivieren und unter **Rollen für Wiki-Freigaben** die berechtigten Rollen auswählen. Das Recht `review_wikis` erlaubt die Freigabe und Ablehnung von Änderungsvorschlägen, aber nicht das allgemeine Veröffentlichen neuer Wiki-Seiten. Zusätzlich sind Bearbeitungsrechte für die betreffende Seite erforderlich. Administratoren und Superadministratoren bleiben berechtigt. Wenn eine berechtigte Rolle kein Wiki-Menü hat, findet sie die Vorschläge unter **Dashboard → Änderungsvorschläge**.

![Separates Recht für Wiki-Freigaben](screenshots/freigaberechte.png)

![Vergleich eines Änderungsvorschlags](screenshots/freigabe.png)

Wurde die Seite seit der Einreichung verändert, ist keine Freigabe möglich. Der Vorschlag muss auf Grundlage der aktuellen Seite erneut eingereicht werden.

### Benachrichtigungen

Aktiviere die E-Mail-Benachrichtigungen in den Metadaten der jeweiligen Wiki-Seite. Nachrichten werden bei Änderungen an Titel oder Inhalt bereits veröffentlichter, nicht passwortgeschützter Seiten versendet. Für den Versand muss die E-Mail-Funktion der Website funktionieren.

### Multisite

Wiki-Inhalte und Einstellungen gehören zur jeweiligen Website. Netzwerkweit aktivierte Installationen richten neu angelegte Websites ein; die Abonnementtabelle ist gemeinsam und verwendet eine Website-ID.

In der **Netzwerkverwaltung → Einstellungen → Wiki** können Netzwerkadministratoren Vorgaben für die Freigabe von Änderungen, das separate Freigaberecht, die Erstellung eigenständiger Wikis, die automatische Wiki-Verlinkung und das automatische Inhaltsverzeichnis festlegen. Ungesperrte Vorgaben gelten für neue Websites und für fehlende lokale Einstellungen; bestehende lokale Einstellungen haben Vorrang. Mit **Für Websites verbindlich sperren** gilt der Netzwerkwert auf allen Websites. Der ursprüngliche lokale Wert bleibt gespeichert und gilt nach dem Entsperren wieder. Die Auswahl der Prüferrollen bleibt Sache der jeweiligen Website.

![Netzwerkvorgaben für Wikis](screenshots/netzwerkvorgaben.png)

Nach der Netzwerkaktivierung kannst du auf derselben Seite unter **Bestehende Websites einrichten** die Einrichtung in Schritten von höchstens 20 Websites starten und fortsetzen. Bereits aktuelle Websites werden übersprungen; archivierte, gelöschte und als Spam markierte Websites bleiben unverändert. Bei einem Fehler prüfst du das Fehlerprotokoll und wiederholst den Schritt. Die Schritte laufen nicht automatisch im Hintergrund. Unabhängig davon werden Websites weiterhin bei ihrem nächsten Aufruf eingerichtet oder aktualisiert.

#### Zentrale Übersicht mit PS Multisite Index

Standardmäßig bleiben Wikis lokal und die zentrale Übersicht ist deaktiviert. Für eine öffentliche Sammelansicht:

1. Aktiviere PS Wiki und PS Multisite Index netzwerkweit.
2. Ergänze in der Netzwerkverwaltung unter **Einstellungen → Multisite Index** bei **Standardposttypen** den Beitragstyp `psource_wiki` in einer eigenen Zeile. Behalte benötigte vorhandene Beitragstypen bei. Abweichende Einstellungen einzelner Websites müssen ebenfalls `psource_wiki` enthalten.
3. Baue den Index für die gewünschten Websites neu auf. Beachte die im Indexer eingestellte Altersgrenze: Ältere Beiträge können fehlen oder später aus dem Index entfernt werden.
4. Trage unter **Einstellungen → Wiki → Zentrale Wiki-Übersicht** die Website-ID der Sammelwebsite ein und speichere. Die ID findest du in der Netzwerkverwaltung bei den Websites; `0` deaktiviert die Übersicht.
5. Füge auf dieser Website einer Seite den Shortcode `[ps_wiki_network]` hinzu.
6. Jede teilnehmende Website muss unter **Wikis → Wiki-Einstellungen** die **Öffentliche Netzwerkübersicht** ausdrücklich aktivieren.

![Freigabe der öffentlichen Netzwerkübersicht](screenshots/netzwerkfreigabe.png)

Die Übersicht zeigt Titel und Links, keine Inhaltskopien. Über das Suchfeld lassen sich die indexierten Titel durchsuchen. Die Seiten bleiben auf ihren ursprünglichen Websites und werden dort bearbeitet. Es erscheinen nur indexierte, veröffentlichte und nicht passwortgeschützte Wikis von freigegebenen Websites; beim Abruf werden Status, Passwort und verfügbare Leserechte erneut geprüft. Die Übersicht enthält nur für anonyme Leser freigegebene Titel. Nach Änderungen kann der Index zeitweise veraltet sein; beim Blättern können deshalb auch leere Seiten auftreten.

**Wichtig:** Aktiviere die Website-Freigabe nur, wenn wirklich alle betroffenen Titel öffentlich sichtbar sein dürfen. Leseschutz durch andere Plugins wird nicht vollständig erkannt, insbesondere wenn sie nur auf der Quell-Website aktiv sind. Auch andere Ausgaben von PS Multisite Index beachten die PS-Wiki-Freigabe nicht automatisch und müssen separat abgesichert werden. Die Titelsuche umfasst keine privaten, passwortgeschützten oder anderweitig zugriffsbeschränkten Inhalte und ist keine Volltextsuche oder automatische websiteübergreifende Verlinkung.

#### Netzwerksuche für Mitglieder

Für angemeldete Benutzer gibt es zusätzlich die getrennte Suche `[ps_wiki_member_search]`. Sie benötigt PS Wiki als Netzwerkaktivierung und die oben ausgewählte zentrale Website, aber keinen PS Multisite Index. Füge den Shortcode auf einer Seite der zentralen Website ein.

Jede teilnehmende Website muss unter **Wikis → Wiki-Einstellungen → Netzwerksuche für Mitglieder** ausdrücklich zustimmen; standardmäßig ist die Funktion aus. Durchsucht werden Titel und Inhalte veröffentlichter und privater Wiki-Seiten. Angezeigt werden nur Titel und Links, keine Inhaltskopien. Passwortgeschützte Seiten sind ausgeschlossen.

Die Suche fragt jede Quell-Website im Browser separat ab. Dort laufen die lokal aktivierten Plugins; die Website prüft Anmeldung, Mitgliedschaft und das Recht `read_post` für jeden Treffer. Netzwerkadministratoren sind auch ohne Mitgliedschaft zugelassen. Bei netzwerkweit aktiviertem Schutz von PS Mitgliedschaften können auch angemeldete Netzwerkmitglieder ohne WordPress-Mitgliedschaft auf der Quell-Website freigegebene veröffentlichte Wikis finden. Für private Wikis benötigen sie weiterhin die entsprechenden WordPress-Leserechte auf der Quell-Website. Treffer hängen von der jeweiligen Anmeldung auf der Quell-Website ab. Bei unterschiedlichen Domains können Browser Drittanbieter-Cookies blockieren; dann muss die Anmeldung beziehungsweise Cookie-Konfiguration für die Quell-Website geprüft werden. JavaScript und eine direkte Browser-Verbindung zu den Quell-Websites sind erforderlich.

**Wichtig:** PS Mitgliedschaften wird für einzelne Quell-Websites und den netzwerkweiten Schutz berücksichtigt. Das Add-on **Spezielle Seiten schützen** benötigt eine Version von PS Mitgliedschaften, die die gezielte Prüfung einzelner Seiten unterstützt; bei älteren Versionen bleibt die Suche auf der betroffenen Website sicherheitshalber gesperrt. Bei weiteren Leseschutz-Plugins muss die jeweilige Regel über `read_post` oder die Wiki-Suchabfrage wirken. Manche Plugins oder eigene Filter schützen Inhalte ausschließlich anhand des aktuellen regulären Seitenaufrufs; solche Regeln erkennt die Suchschnittstelle nicht automatisch. Im Zweifel die Freigabe ausgeschaltet lassen und die konkrete Plugin-Kombination prüfen. Die Freigabe der öffentlichen Netzwerkübersicht ist davon unabhängig.

Es werden maximal 20 Websites gleichzeitig berücksichtigt und höchstens drei Quell-Websites parallel abgefragt. Pro Quell-Website wird in Abschnitten von 30 Kandidaten gesucht; ein Abschnitt kann wegen fehlender Leserechte leer sein, obwohl spätere Abschnitte Treffer enthalten. Die Schaltfläche **Nächsten Abschnitt prüfen** ist daher auch bei leeren Abschnitten verfügbar. Suchantworten dürfen nicht öffentlich zwischengespeichert werden; Cache-Plugins und Proxys müssen die AJAX-Endpunkte ausschließen.

## Integrationstests

Auf einer **Testinstallation** mit aktiviertem Plugin und mindestens einem Administrator:

```sh
wp eval-file wp-content/plugins/ps-wiki/tests/integration.php
```

Der Test legt temporäre Inhalte und Abonnements an und entfernt sie anschließend. Er ersetzt keine Tests auf allen unterstützten WordPress-, ClassicPress- und Multisite-Konfigurationen.
