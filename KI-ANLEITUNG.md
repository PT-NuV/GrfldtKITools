# Anleitung für KI-Assistenten: IPSView-Ansichten mit „Grfldt KI Tools für IPSView“ bauen

Diese Datei richtet sich an einen KI-Assistenten, der über den Symcon-MCP-Server mit einer Symcon-Installation
verbunden ist und für den Nutzer IPSView-Ansichten lesen, bauen oder ändern soll. Sie enthält alles, was dafür nötig
ist: wie das Modul angesprochen wird, wie man sicher arbeitet und die wichtigsten Regeln des IPSView-Dateiformats.

Grundlage des Formatteils ist die Datenmodell-Referenz von Andreas Brauneis, dem Entwickler von IPSView (Stand
Oktober 2026, IPSView 6.5). Die Referenz selbst liegt dem Modul nicht bei.

---

## 1. Verbindung zum Modul

Das Modul wird als Instanz „Grfldt KI Tools für IPSView“ angelegt (Modul `GrfldtKITools`, Präfix `GKT`). Unter der Instanz
liegen drei Variablen (die ersten beiden versteckt):

| Ident | Name | Zweck |
|---|---|---|
| `Command` | Befehl | Befehl als JSON-Text hineinschreiben, mit `RequestAction` |
| `Result` | Ergebnis | Antwort als JSON-Text, mit `GetValue` lesen |
| `AllowCreateView` | Neue Ansicht anlegen erlauben | Freigabe für `createView`; **nur der Nutzer schaltet sie ein** |

So findest du sie:

1. Instanz suchen, z. B. mit `symcon_find` (query „Grfldt KI Tools“ oder module „GrfldtKITools“).
2. Die Kinder der Instanz auflisten und die IDs der Variablen `Befehl` und `Ergebnis` merken.

So sendest du einen Befehl:

1. `RequestAction(<Befehl-ID>, '{"cmd":"ping"}')`. Den JSON-Text als normalen Text übergeben, nicht zusätzlich
   in Anführungszeichen setzen.
2. Danach `GetValue(<Ergebnis-ID>)`. Der Befehl läuft synchron, das Ergebnis steht sofort bereit.
3. Antwortform: `{"ok":true,"id":…,"time":…,"result":…}` oder `{"ok":false,"error":"…"}`.
   Ein optionales Feld `"id"` im Befehl wird in der Antwort zurückgegeben.

Einfacher, wenn der MCP-Server `symcon_call` anbietet: `symcon_call` mit `GKT_Execute` und den Argumenten
`{"InstanceID": <Instanz-ID>, "Command": "<JSON>"}`; das liefert dieselbe Antwort direkt zurück.

`{"cmd":"describe"}` liefert die aktuelle Liste aller Befehle, Operationen, Elementtypen und Hinweise.

## 2. Arbeitsregeln

1. **Erst lesen, dann ändern.** Mit `listViews` die Ansichten finden, mit `outline` den Aufbau lesen, mit
   `getControls` einzelne Elemente vollständig ansehen. Element-Nummern (`ItemID`) nie raten.
2. **Jede Änderung zuerst mit `"dryRun":true` schicken.** Erst wenn die Probe ohne Fehler durchläuft, ohne
   `dryRun` wiederholen.
3. **Der Designer muss geschlossen sein.** Ist die Ansicht im IPSView Designer offen, überschreibt dessen nächstes
   Speichern die Änderungen des Moduls. Das gilt auch für einen Designer-Tab, der schon länger offen ist: Er hält
   den alten Stand und schreibt ihn beim Speichern zurück. Den Nutzer bitten, den Designer vor der Arbeit **frisch zu
   öffnen bzw. neu zu laden** und nach dem Speichern zu schließen. Ab Version 1.5 meldet das Modul in `outline` und
   `apply` unter `externalChange`, wenn die Ansicht seit dem letzten Speichern durch das Modul anderweitig geändert
   wurde; ist der Elementzähler kleiner geworden, wurde vermutlich ein alter Stand zurückgeschrieben. Dann sofort mit
   dem Nutzer klären und gegebenenfalls eine Sicherung zurückspielen.
4. **Sicherungen nutzen.** Vor jedem Speichern legt das Modul automatisch eine Sicherung an (`backups`,
   `restore`). Bei einem Fehler zurückspielen statt von Hand zu reparieren. Ab Version 1.6: mit `diff` sehen, was
   sich seit einer Sicherung geändert hat, und mit `restorePage` nur eine einzelne Seite zurückholen. Bei `apply`
   einen kurzen Vermerk in `note` mitgeben (z. B. `"Garten: Robby-Karte neu"`); er steht im Namen der Sicherung und
   hilft später beim Finden des richtigen Stands. Ab Version 1.7 bleiben alle Sicherungen der letzten Tage erhalten
   (`BackupKeepAllDays`, Standard 3), dazu die neuesten 20 und je Tag eine der letzten 14 Tage; begrenzt durch
   `BackupMaxMB` (Standard 200 MB je Ansicht).
   - **Hinweise nach `apply` lesen.** Ab Version 1.6 prüft das Modul die geänderten Seiten auf Überlappungen,
     Elemente über dem Karten- oder Seitenrand, zu niedrige Texte und unpassende Werte von Werteknöpfen und meldet das
     unter `hints`. Ab 1.7 kommen vermutlich zu breite Texte hinzu (Schätzung, siehe „Textbreite“ in Abschnitt 7);
     Elemente auf derselben Variable (z. B. Fenstersymbol mit Zustandstext) gelten nicht mehr als Überlappung.
     Ab 1.7.1 zählt bei Texten für Überlappungen nur der geschätzte Textbereich (kurze Legendentexte in breiten
     Feldern lösen keinen Hinweis mehr aus). Diese Hinweise vor dem Speichern (beim `dryRun`) beheben oder dem Nutzer begründen.
   - **Nicht parallel arbeiten.** Arbeiten zwei Unterhaltungen gleichzeitig an derselben Ansicht, überschreiben sie
     sich gegenseitig. Vor größeren Umbauen mit `backups` prüfen, ob kurz vorher jemand anderes gespeichert hat.
5. **Nur ändern, was gewünscht ist.** Lizenz-, Versions-, Passwort-, Farb- und Sondereinstellungen bestehender
   Ansichten nicht anfassen. Das Modul schützt die wichtigsten davon.
6. **Nur echte IDs verwenden.** Jede Symcon-Objekt-ID in `ID` muss existieren (vorher mit `symcon_find` prüfen).
   Seitennamen in Verweisen müssen exakt stimmen, einschließlich Groß-/Kleinschreibung.
7. **Den Nutzer prüfen lassen.** Das Modul kann nicht sehen, wie die Ansicht auf dem Gerät aussieht. Nach jeder
   sichtbaren Änderung den Nutzer bitten, die Ansicht zu prüfen. Der Zwischenspeicher von IPSViewConnect wird nach
   jedem Speichern automatisch geleert; geöffnete Clients laden die Ansicht dann meist von selbst neu. Hat die KI
   einen Browser, kann sie die Web-Ansicht von IPSViewConnect selbst ansehen; das Kennwort gibt der Nutzer ein, und
   ein Neuladen der Seite fragt es erneut ab.
8. **In kleinen Schritten bauen.** Lieber eine Seite oder Karte nach der anderen als eine ganze Ansicht auf einmal.
9. **Medien der Ansicht ablegen**, wo der Nutzer es möchte (z. B. eine eigene Kategorie für IPSView-Medien).
10. **Neue Ansichten nur mit Freigabe.** `createView` legt ein Objekt außerhalb der Instanz an und funktioniert nur,
    wenn der Nutzer die Variable „Neue Ansicht anlegen erlauben“ (Ident `AllowCreateView`) eingeschaltet hat. Den
    Nutzer darum bitten; **diesen Schalter niemals selbst setzen**. Er schaltet sich nach dem Anlegen wieder aus.

## 3. Befehle

| Befehl | Parameter | Zweck |
|---|---|---|
| `ping` | – | Modulversion und ob die IPSViewAPI gefunden wurde (`api`) |
| `describe` | – | Befehle, Operationen, Typen, Hinweise |
| `listViews` | – | alle IPSView-Ansichten (Medienobjekte vom Typ IPSView) mit `format` (`6.5`/`7`) und `editable` |
| `outline` | `view`, `page?` | Seiten und Elemente als Tabelle: ItemID, Typ, Objekt-ID, X, Y, Breite, Höhe, Text {Parent/Objekt}, Menüziele |
| `getControls` | `view`, `page`, `items` | Elemente vollständig |
| `getPage` | `view`, `page` | Seite vollständig |
| `getView` | `view`, `keys?` | Einstellungen der Ansicht (ohne Seiten, Bilder, Passwort, Lizenz) |
| `apply` | `view`, `ops`, `dryRun?`, `note?` | Änderungen anwenden (siehe Abschnitt 4); `note` = kurzer Vermerk für die Sicherung |
| `createView` | `name`, `template` | neue Ansicht mit den Einstellungen (Gerät, Vorgaben) einer bestehenden Ansicht und leerer Hauptseite; nur nach Freigabe durch den Nutzer (siehe Abschnitt 2) |
| `backups` / `restore` | `view` / `view`, `backup` | Sicherungen auflisten (neueste zuerst, mit Zeit und Vermerk) / ganze Ansicht zurückspielen |
| `diff` | `view`, `backup`, `page?` | Unterschiede zwischen einer Sicherung und dem aktuellen Stand: Seiten, Elemente hinzugefügt / entfernt / geändert (ab 1.6) |
| `restorePage` | `view`, `backup`, `page`, `dryRun?`, `note?` | nur eine Seite aus einer Sicherung zurückholen, der Rest der Ansicht bleibt (ab 1.6) |
| `resetCache` | – | Zwischenspeicher von IPSViewConnect leeren |
| `icons` | – | interne Icons von IPSView: Nummer → Name |
| `apiDoc` | `topic?` | Anleitung und Schemas der IPSViewAPI für das Format 7 (`overview`, `index`, `controls/…`, `schema/…`), ab 1.8 |

Alle Befehle mit `view` funktionieren ab 1.8 für Ansichten in beiden Formaten (Format 7 siehe Abschnitt 12).

## 4. Operationen für `apply`

Alle Operationen eines `apply` werden zusammen geprüft und gespeichert. Schlägt eine fehl, wird nichts gespeichert.

| Operation | Parameter | Hinweise |
|---|---|---|
| `setView` | `values` | Einstellungen der Ansicht; geschützte Felder werden abgelehnt |
| `addPage` | `name`, `title?`, `kind?`, `width?`, `height?`, `values?` | `kind`: `standard` (Seite für einen Container, Standard), `popup`, `alternateMain` |
| `setPage` | `page`, `values` | Seiteneinstellungen |
| `renamePage` | `page`, `to` | Verweise werden mit umbenannt |
| `deletePage` | `page` | Hauptseite nicht löschbar |
| `addControls` | `page`, `controls:[…]` | jedes Element mit `Type` und Feldern; optional `ref` für die Rückgabe der neuen ItemID |
| `updateControls` | `page`, `items`, `values` oder `page`, `updates:[{item, values}]` | Wert `null` entfernt ein Feld; ab 1.7 einzelne Werte als `"Widget.<Schlüssel>"` oder `"Font.Size"`/`"Font.isBold"`/`"Font.FontFamily"` |
| `deleteControls` | `page`, `items` | |
| `moveControls` | `page`, `items` oder `"all"`, `dx`, `dy` | verschieben |
| `transferControls` | `from`, `to`, `items`, `dx?`, `dy?` | auf eine andere Seite verschieben |
| `copyControls` | `from`, `to?`, `items`, `dx?`, `dy?`, `replaceIds?`, `replaceText?`, `ref?` | Elemente kopieren (neue ItemIDs); mit `ref` liefert `refs` die neuen ItemIDs |
| `copyPage` | `page`, `to`, `title?`, `replaceIds?`, `replaceText?` | Seite samt Elementen kopieren, z. B. ein Popup für einen weiteren Raum |
| `addImage` | `media` oder `file` oder `data`, `md5?`, `ref?` | Bild in die Ansicht aufnehmen; `md5` (ab 1.7) = Prüfsumme der Bilddaten, bei Abweichung bricht die Anweisung ab; Ergebnis `refs` enthält die Bildkennung; mit `ref` in derselben Anweisung als `"ref:Name"` nutzbar |
| `setBackground` | `page`, `media`/`file`/`hash`, `layout?` | Seitenhintergrund (siehe Hinweis zu Handys in Abschnitt 6) |

Komfortfunktionen des Moduls:

- **Farben** als `"#RRGGBB"` oder `"#AARRGGBB"`; das Modul wandelt sie in Farbobjekte um.
- **IPSInlinePage** mit `"container":"content"` (Containerrolle) und `"page":"Seitenname"` (Startseite).
- **IPSInlineButton/IPSInlineImage** mit `"target":"content"` und `"page":"Seitenname"`.
- **Interne Icons** in `Image1`, `Image2`, `PageImage` und `Associations[].Image` als `"icon:Thermostat"`,
  `"icon:3008"` oder `3008`.
- **Verweise `"ref:Name"`** (ab 1.4): Ein Text `"ref:Name"` wird durch das Ergebnis einer früheren Operation derselben
  Anweisung ersetzt, die `"ref":"Name"` hatte: Bildkennung bei `addImage`, ItemID bei `addControls`. So lässt sich ein
  Bild aufnehmen und im selben `apply` verwenden, ohne die Kennung abzuschreiben:
  `{"op":"addImage","data":"…","ref":"lampe_an"}`, danach `"Image1":"ref:lampe_an"`. Ein unbekannter Verweis bricht
  die Anweisung ab.
- **`Widget`** darf mit beliebiger Schreibweise und Zahlen/Wahrheitswerten übergeben werden; das Modul schreibt die
  Schlüssel klein und die Werte als Text.
- **Einzelne Werte ändern** (ab 1.7): `{"op":"updateControls","page":"…","updates":[{"item":12,"values":
  {"Widget.dynamicscaling":true,"Font.Size":14}}]}` ändert nur diese Werte; das übrige Widget bzw. die übrige Schrift
  bleibt. `null` entfernt einen Widget-Schlüssel. Vorher musste das ganze Widget-Objekt gelesen und zurückgeschrieben werden.
- Das Modul vergibt `ItemID`, `ItemName` und `ItemIdx` selbst.
- **Kopieren mit Austausch** (ab 1.5): `replaceIds` ist ein Objekt `{"alte ID":"neue ID"}` und gilt für `ID`,
  `Widget.objectid`, `Widget.id2`, `WidgetVars.WidgetID` und die Variablen in `Remote`; `replaceText` ersetzt
  Textteile in `Text1`, `Text2`, `Prefix`, `Suffix`, den Seitenverweisen und `Widget.longpressparam`. Beispiel: ein
  Heizungs-Popup für einen anderen Raum:
  `{"op":"copyPage","page":"EG Heizung Wohnzimmer","to":"DG Heizung Bad","replaceIds":{"11111":22222,"33333":44444},"replaceText":{"Wohnzimmer":"Bad"}}`.
  So bleiben Gestaltung und Abstände einheitlich, und es muss nicht jedes Element neu beschrieben werden.

Beispiel:

```json
{"cmd":"apply","view":12345,"dryRun":true,"ops":[
  {"op":"addControls","page":"Wohnzimmer","controls":[
    {"Type":"IPSToggleButton","ID":23456,"LocationX":40,"LocationY":40,"Width":160,"Height":48,
     "Text1":"Licht an","Text2":"Licht aus","AutoSize":false,"TextAlign":5,
     "ForeColor1":"#1d2420","BackColor1":"#f5b453","ForeColor2":"#eef2ec","BackColor2":"#262e29",
     "CR1":10,"CR2":10,"CR3":10,"CR4":10,"Font":{"Size":16,"isBold":true},"ref":"licht"}
  ]}
]}
```

## 5. Aufbau einer Ansicht

Eine Ansicht ist ein JSON-Objekt mit Einstellungen, der Liste `Pages` (alle Seiten, nicht verschachtelt) und der Liste
`Images` (eingebettete Bilder). Jede Seite hat eine Liste `Controls`.

### Ansicht

- `Width`/`Height`: Koordinatenraum der Ansicht (z. B. 1280 × 800 für ein Tablet quer).
- `Hardware`, `Orientation` (`Landscape`/`Portrait`): Zielgerät.
- `ItemID`: nächste freie Element-Nummer (pflegt das Modul).
- Lizenz-, Passwort- und Versionsfelder nie ändern.

### Seitenarten

Eine Seite hat kein Typfeld; die Art ergibt sich aus Kennzeichen. Pro Seite nur eines setzen.

| Art | Kennzeichen | Zweck |
|---|---|---|
| Hauptseite | `IsMainPage: true` | Grundgerüst, meist mit Kopfzeile und Containern; genau eine |
| Container-Seite | `IsInline: true` | Inhalt, der in einem Container (IPSInlinePage) angezeigt wird |
| Popup | `IsPopup: true` | wird über IPSDetailButton/IPSDetailImage geöffnet |
| Registerseite | keine Kennzeichen | Tab-Layout (mindestens zwei solcher Seiten) |
| Bedingte alternative Hauptseite | `IsAlternateMain: true` | ersetzt die Hauptseite auf passenden Geräten |
| Ordner | `IsFolder: true` | nur zur Ordnung im Designer |
| Eigenes Element (Definition) | `IsCustomControl: true` | wiederverwendbares Element (siehe Abschnitt 10) |

**Seiten in Containern, Popups und alternative Hauptseiten brauchen eine Größe in `PopupWidth`/`PopupHeight`.**
Fehlt sie (0), bleibt der Container leer. `addPage` setzt die Größe automatisch (Standard: Größe der Ansicht).

### Bewährtes Grundgerüst: Kopfzeile mit Menü und Inhaltsbereich

1. Hauptseite: Kopfzeile als `IPSShapeRect` (z. B. 0/0, 1280 × 76), Titel als `IPSTxtLabel`, Menüknöpfe als
   `IPSInlineButton`.
2. Darunter ein `IPSInlinePage` als Container: `"container":"content"`, Startseite in `"page"`, z. B. 0/76,
   1280 × 724.
3. Jede Inhaltsseite mit `addPage` (`kind: standard`, Größe = Größe des Containers, hier 1280 × 724).
4. Jeder Menüknopf mit `"target":"content","page":"<Seite>"`. Beim Menüknopf gilt `ForeColor1`/`BackColor1` für
   die aktive Seite, `ForeColor2`/`BackColor2` für die übrigen.

Containerrollen (`Digits` eines IPSInlinePage): 1 Main, 2 Header, 3 Menu, 4 Navigation, 5 Detail, 6 Content,
7 Info, 8 Popup, 9 Detailmenü, 10 Fuß. Scrollrichtung in `TextAlign`: 0 senkrecht, 1 waagerecht, 2 beides.

### Größenanpassung (`ResizeOption` der Seite)

| Wert | Wirkung | Erlaubt für |
|---|---|---|
| 0 | keine Anpassung (Standard) | alle |
| 1 | an das Gerät anpassen | Haupt-, Alternativ-, Popup-Seiten |
| 2 | an Containergröße anpassen | Container-Seiten |
| 3 / 4 | nur Breite / nur Höhe an Container | Container-Seiten |
| 5 | an Gerät anpassen, Seitenverhältnis halten | Popups |
| 6 | an Containerbreite skalieren (Höhe proportional) | Container-Seiten |
| 11 / 61 | wie 0 / 6, zusätzlich zoombar | Container-Seiten |

Die Elemente werden dabei je nach ihren Ankern mit angepasst. Das Modul prüft, ob Wert und Seitenart zusammenpassen.

## 6. Elemente

Jedes Element braucht `Type`, `LocationX`, `LocationY`, `Width`, `Height`; `ID` nur bei Bindung an ein
Symcon-Objekt (sonst 0). Optionale Felder weglassen statt mit 0 zu füllen: fehlende Werte erben Vorgaben der Ansicht.
Nur die Typen aus der Liste verwenden; das Modul lehnt andere ab.

### Häufige Typen

| Zweck | Type | Wichtige Felder |
|---|---|---|
| fester Text | `IPSTxtLabel` | `Text1`, `TextAlign`, `ForeColor1`, `BackColor1`, `Font` |
| Variablenwert anzeigen | `IPSVarLabel` | `ID`, `Step` (Darstellungsart), `Digits`, `Prefix`, `Suffix`, `TextAlign`, `ForeColor1`, `Font` |
| Ein/Aus schalten | `IPSToggleButton`, `IPSSwitch`, `IPSCheckBox` | `ID` (boolesche Variable), Text/Farben für an (1) und aus (2) |
| festen Wert setzen | `IPSValueButton` | `ID`, `ValueSelected` (Typ passend zur Variable), Text/Farben aktiv/inaktiv |
| Auswahl aus Zuordnungen | `IPSAssociationButton` | `ID`, `Associations` |
| Wert schrittweise ändern | `IPSRangeButton` | `ID`, `Min`, `Max`, `Step` |
| Schieberegler | `IPSSlider` (`IPSSliderVertical`) | `ID`, `Widget.minvalue`, `Widget.maxvalue`, `Widget.step` |
| Seite im Container laden | `IPSInlineButton` | `Inline…`-Feld mit Seitenname (Komfort: `target`/`page`) |
| Popup öffnen | `IPSDetailButton` | `Text1` Beschriftung, `Text2` Popup-Seitenname, `Digits` Popup-Position |
| Bild / Icon | `IPSImage` | `Image1`, `AutoSize` (Seitenverhältnis halten) |
| Fläche, Kreis, Linie | `IPSShapeRect`, `IPSShapeCircle`, `IPSShapeLineH`, `IPSShapeLineV` | `BackColor1`, `BorderColor1`, `BW`, `CR1`–`CR4` |
| Schatten | `IPSShadow` | `BackColor1`, `Widget.shadowcolor`, `Widget.shadowblurradius`, … |
| HTML aus Stringvariable | `IPSHTMLBox` | `ID` (Stringvariable mit HTML) |
| Diagramm | `IPSWidgetIPSViewChart` | `ID`, `Widget.objectid` (Archiv-/Diagrammobjekt), `Widget.timeperiod` |
| Container | `IPSInlinePage` | siehe Abschnitt 5 |

Text-Bild-Varianten (`IPSImageButton`, `IPSToggleImage`, `IPSValueImage`, `IPSInlineImage`, `IPSDetailImage` usw.)
verhalten sich wie die Button-Typen, zeigen aber `Image1`/`Image2`.

### Felder mit typabhängiger Bedeutung

| Feld | Bedeutung |
|---|---|
| `Text1` / `Text2` | Text bzw. Text „an“ / Text „aus“; bei IPSInlinePage Startseite; bei IPSDetailButton `Text2` = Popup-Seite |
| `Step` | bei IPSVarLabel Darstellungsart (siehe unten), bei Range-Buttons Schrittweite |
| `Digits` | Nachkommastellen (Standard 0); bei IPSInlinePage Containerrolle; bei Popup-Auslösern Popup-Position |
| `AutoSize` | bei Bildern Seitenverhältnis halten; bei Texten automatische Größe (für feste Layouts `false`) |
| `TextAlign` | 1–9: oben/mitte/unten × links/mittig/rechts (z. B. 4 mitte links, 5 mittig, 6 mitte rechts); 100–108 Bild-Text-Anordnung bei Knöpfen (103 Bild vor Text, mittig) |

### Wertanzeige (`IPSVarLabel`): Darstellungsart in `Step`

| Wert | Darstellung |
|---|---|
| 0 | Zahl mit `Digits`, `Prefix`, `Suffix` (**Einheit aus dem Symcon-Profil erscheint hier nicht**, `Suffix` z. B. `" °C"` setzen) |
| 1 | Zuordnungen (`Associations`) |
| 2 | Prozent (mit `Min`/`Max`) |
| 3 / 4 / 5 | Zeitstempel / Datum / Uhrzeit; eigenes Format in `Text2`, z. B. `"dd.MM. HH:mm"` |
| 6 | Formatierung aus Symcon übernehmen (Einheit, Nachkommastellen, Zuordnungstexte aus Profil bzw. Darstellung) – **die beste Wahl für Variablen mit Profil** |
| 100 | Text: **nur bei `IPSFlowText`**; bei `IPSVarLabel` bleibt das Feld sonst leer (das Modul lehnt es ab) |

### Farben, Schrift, Ebenen

- Farben auf Element-, Seiten- und Ansichtsebene sind Objekte `{"A":255,"R":…,"G":…,"B":…}`. Verlauf über
  `A2`/`R2`/`G2`/`B2`, `Type` (0 waagerecht, 1 senkrecht, 2 radial, 3 ohne Verlauf) und `Pattern` (`"12"`,
  `"121"`, `"1221"`). Mit dem Modul einfach `"#RRGGBB"` übergeben.
- Farben **innerhalb von `Widget`** sind Text: `"#2878DC"`, `"40;120;220"`, `"transparent"`.
- `ForeColor1` Text/„an“, `ForeColor2` Text „aus“, `BackColor1` Hintergrund/„an“, `BackColor2` Hintergrund „aus“,
  `BorderColor1` Rahmen; `BW` Rahmenbreite; `CR1`–`CR4` Eckenradien (oben links, oben rechts, unten rechts, unten links).
- `Font`: `{"FontFamily":"…","Size":16,"isBold":true,"isItalic":false}` (kleines `is…`).
- `ItemLayer`: 1 Hintergrund, 2 Mitte (Standard), 3 Vordergrund, 4 Overlay. Für Karten: Fläche auf 1, Inhalt auf 2.

### Zuordnungen (`Associations`)

```json
[{"Idx":0,"Value":false,"Text":"Zu"},
 {"Idx":1,"Value":true,"Text":"Offen","ForeColor":{"A":255,"R":255,"G":255,"B":255},"BackColor":{"A":255,"R":200,"G":60,"B":60}}]
```

`Value` muss zum Typ der Variable passen (boolesch, Zahl oder Text); `Begin`/`End` für Bereiche. Bei
`IPSAssociationImage` und `IPSAssociationButton` gehört zu jeder Zuordnung ein Bild in `Image` (Bildkennung, Icon
oder `"ref:Name"`). Das Modul prüft vor dem Speichern, ob diese Bilder in der Ansicht vorhanden sind.

### Dynamik (`Remote`)

Über das Objekt `Remote` lassen sich Eigenschaften an Variablen binden, z. B. `VariableVisible`/`VariableHidden`
(Element nur unter einer Bedingung zeigen), `VariableText`, `VariableForeground`, `VariableBackground`,
`VariableReadonly`. Werte sind Symcon-Variablen-IDs (0 = keine Bindung).

Achtung: `VariableVisible` an einem `IPSShapeRect` hat im Test nicht gewirkt (das Element blieb unsichtbar). Für
Anzeigen, die sich mit einem Zustand ändern sollen, besser ein schreibgeschütztes Schalt-Element verwenden (siehe
„Zustandsanzeige“ unter Bewährte Muster).

### `Widget`

Typabhängige Zusatzeinstellungen, z. B. `minvalue`/`maxvalue`/`step` bei Schiebereglern, `htmlrenderer` bei
HTML-Boxen, `hidden`/`visible`, Rasterwerte (`grididx`, `gridcolspan`, `gridrowspan`). Schlüssel immer klein, Werte
als Text (das Modul wandelt um). Nicht mit `WidgetVars` verwechseln (Bindung eines Bedienelements an ein anderes
Element, z. B. Legende eines Diagramms schalten).

## 7. Bilder und Icons

- **Eigene Bilder** (PNG, JPEG) mit `addImage` aufnehmen: aus einem Bild-Medienobjekt (`media`), einer Datei im
  Symcon-Ordner (`file`) oder direkt als Base64 (`data`, höchstens 1 MB). Die zurückgegebene Kennung in `Image1`
  eines `IPSImage` eintragen. Gleiche Bilder werden nur einmal gespeichert.
- **Interne Icons** brauchen kein eigenes Bild: Nummer oder `"icon:Name"` direkt in `Image1`. Die vollständige
  Liste liefert `{"cmd":"icons"}`. Häufig gebraucht:

| Nr. | Icon | Nr. | Icon | Nr. | Icon |
|---|---|---|---|---|---|
| 1001 | Home | 3005 | Bulb | 3039 | Solar Power |
| 1002 | Power | 3006 | Lamp | 3044 | Charging Station |
| 1004 | Settings | 3007 | Light | 3056 | Humidity |
| 1015/1016 | Lock Closed/Open | 3003 | Shutter | 3061 | Sprinkler |
| 2002 | Warning | 3008 | Thermostat | 4003 | Kitchen |
| 2009 | Info | 3009 | Door | 4006 | Couch |
| 2013 | Battery | 3010 | Window | 4014 | Garage |
| 2015 | Security | 3033 | Sun | 4027 | Moon |

- **Eigene Symbole per Base64:** klein halten (z. B. 24–48 px, als PNG mit wenigen Farben, möglichst unter
  1,2 KB Base64), damit beim Übertragen keine Zeichen verloren gehen. Ab 1.7 die MD5-Prüfsumme der Bilddaten in
  `md5` mitgeben: Ein Abschreibfehler im Base64 fällt dann sofort auf, statt ein kaputtes Bild zu speichern. Am
  sichersten mit `"ref:Name"` arbeiten; wer Kennungen von Hand einträgt, prüft sie vorher mit einem `dryRun` des
  `addImage`.
- **Größere Bilder** (z. B. ein Grundriss mit einigen KB) besser als Bild-Medienobjekt in Symcon ablegen und mit
  `media` aufnehmen. Wird der Base64-Text dafür in Stücken übertragen, jedes Stück und das Ganze mit einer Prüfsumme
  kontrollieren; sich wiederholende Stücke lassen sich auf dem Server mit `str_repeat` nachbauen statt abzuschreiben.
- **Wichtig für Smartphones:** Seitenhintergründe (`setBackground`) werden auf kleineren Geräten nicht mitskaliert.
  Grundrisse und andere Bilder, die mitskalieren sollen, als `IPSImage`-Element anlegen.

### Diagramme

- `IPSWidgetIPSViewChart` (von IPSView gezeichnet) und `IPSWidgetMediaChart` zeigen ein **Symcon-Diagramm-Objekt**
  (Medium Typ 4) oder eine einzelne archivierte Variable. Beim Element `ID` **und** `Widget.objectid` auf dieses
  Objekt setzen; fehlt `objectid`, zeigt IPSView nur den Platzhalter „Chart“ (das Modul übernimmt ab 1.5 die `ID`
  und meldet fehlende Angaben unter `hints`).
- Ein Diagramm-Objekt per Skript anlegen: `IPS_CreateMedia(4)`, dann zuerst `IPS_SetMediaFile($id,
  'media/<id>.chart', false)`, erst danach `IPS_SetMediaContent($id, base64_encode(json_encode($cfg)))`. Ohne Datei
  bleibt der Inhalt leer.
- Aufbau: `{"stacking":"presentation","datasets":[{"variableID":12345,"title":"Ist","strokeColor":"#f5b453",
  "fillColor":"clear","side":"left","visible":true}, …]}`. `fillColor` `"clear"` zeichnet eine Linie ohne Fläche.
  Reihen mit unterschiedlichen Variablenprofilen bekommen eigene Achsen; mit `"profile":"~Temperature.Room"` an einer
  Reihe teilen sie sich eine Achse. Boolesche Reihen (`"type":"bool"`) werden als Band gezeichnet (Fläche bei
  `true`); mit `"side":"right"` und `Widget.showaxes` `"1"` erscheint keine 0/1-Achse, mit `"title":" "` keine
  Beschriftung im Diagramm. Soll das Band den umgekehrten Zustand zeigen (z. B. „Ventil offen“, wenn die Variable
  `true` bei „Zu“ ist), eine archivierte Hilfsvariable verwenden.
- Bewährte `Widget`-Werte: `timeperiod` `"1"` (Tag), `continuousspan` `"true"` (gleitende 24 Stunden statt
  Kalendertag), `pointdotradius` `"0"`, `graphlinewidth` `"2"`, `showlegend`, `showtooltips` `"2"`, `dynamicscaling`
  `"true"` mit `dynamicscalingtype` `"0"`, `scalefontcolor`/`scalegridcolor`/`scalelinecolor`.
- Die Variablen müssen archiviert werden. **Leeres Diagramm trotz Archivdaten:** Das Diagramm nutzt die stündlichen
  Aggregate; fehlen sie, mit `AC_ReAggregateVariable` neu berechnen lassen.

### Bewährte Muster

- **Grundriss mit Bedienelementen:** Grundriss als `IPSImage` auf Ebene 1, Bedienelemente auf Ebene 3. Rollos und
  Raffstores außen vor das jeweilige Fenster setzen, damit der Grundriss frei bleibt. Ein Rollo-Feld: `IPSShapeRect`
  als Fläche, zwei `IPSValueButton` (↑ mit `ValueSelected` 0, ↓ mit 100) und dazwischen ein `IPSVarLabel` mit `Step` 6.
- **An/Aus als Symbol** (Licht, Steckdose): `IPSToggleImage` mit `Image1` = Bild „an“ (z. B. leuchtend),
  `Image2` = Bild „aus“ (grau), `BackColor1`/`BackColor2` `"#00000000"` (durchsichtig), ohne Text.
- **Zustand als Bild** (Fenster zu/gekippt/offen): `IPSAssociationImage` mit `Readonly: true` und `Associations`
  mit `Image` je Wert.
- **Kleine Symbole mit großer Tippfläche:** Tippflächen sollten wie bei den übrigen Bedienelementen etwa 40 × 40
  groß sein, auch wenn das Symbol klein erscheinen soll. Dafür das Bild mit durchsichtigem Rand anlegen (z. B. ein
  48-px-Bild mit einem 22-px-Punkt in der Mitte) und das Element 40 × 40 groß machen; das Bild wird auf die
  Elementgröße skaliert, der Punkt bleibt klein.
- **Mehrere Symbole für einen Schalter** (z. B. acht Deckenspots an einem Kreis): jedes Symbol als eigenes
  `IPSToggleImage` auf dieselbe Variable, jedes mit eigener Tippfläche (siehe oben). Symbole, die im Raum auf einer
  Linie liegen, auch im Plan auf einer Geraden mit gleichen Abständen anordnen. Überlappende Tippflächen sind hier
  unproblematisch, weil alle dasselbe schalten. Keinen durchsichtigen Sammelschalter darüberlegen: Jedes Symbol soll
  sich wie die anderen Lichter bedienen lassen.
- **Langes Drücken öffnet ein Popup** (z. B. kurz tippen = Licht an/aus, lang drücken = Helligkeit):
  `Widget.longpressaction` `"20"` und `Widget.longpressparam` = Name der Popup-Seite. Das Modul prüft, ob die Seite
  existiert.
- **Texthöhe:** Text- und Wertfelder mindestens 1,7 × Schriftgröße hoch machen (je Zeile), z. B. Schrift 12 → 21,
  Schrift 16 → 28, Schrift 26 → 45. Darunter schneidet IPSView Unterlängen wie g, p, y teilweise ab. Text mittig
  ausrichten (`TextAlign` 4–6); Felder dürfen dafür größer als der sichtbare Text sein, sollten aber keine Knöpfe
  überdecken (sonst fangen sie dort das Antippen ab).
- **Textbreite:** Schriftgrößen sind Punkt, ein Zeichen braucht im Mittel etwa 0,52 × Schriftgröße × 1,33 Pixel
  (fett etwa 0,56). Faustregel bei Schrift 13: rund 9 px je Zeichen, „an bei Bewegung, aus nach 2 min“ braucht also
  fast 300 px. Bei Wertanzeigen an den **längsten** möglichen Text denken, nicht an den aktuellen: Profiltexte wie
  „Keine Bewegung“ sind länger als „Bewegung“. Zu schmale Felder schneiden ab oder brechen in eine unsichtbare zweite
  Zeile um. Ab 1.7 schätzt das Modul die Breite und meldet verdächtige Felder unter `hints`.
- **Regler ohne Teilstriche:** `IPSSlider` mit `Widget.tickheight` `"0"`.
- **Fortschrittsbalken** (z. B. Akku): `IPSProgressbar` mit `Widget.minvalue`/`maxvalue`, `tickheight` `"0"`,
  `trackcoloractive`, `trackcolorinactive`, `tracksizeactive`, `tracksizeinactive`. Diese Schlüssel wirken auch hier,
  obwohl die Referenz sie nur beim Schalter nennt.
- **Zustandsanzeige** (z. B. Signalbalken wie am Handy, „welche Röhre heizt“): je Balken ein `IPSToggleButton` mit
  `Readonly: true`, ohne Text, `BackColor1` = Farbe „an“, `BackColor2` = Farbe „aus“, gebunden an eine boolesche
  Hilfsvariable. Die Hilfsvariablen setzt ein kleines Skript mit Ereignissen auf die Quellwerte (z. B. dBm → 0–4
  Balken).
- **Schaltknopf mit Symbol vor dem Text** (Licht, Steckdose in einer Liste): `IPSToggleButton` mit `Image1`
  (Symbol leuchtend), `Image2` (Symbol grau) und `TextAlign` 105 (Bild vor Text, links). Für „an“ die Fläche leicht
  tönen und den Text hell, für „aus“ grau. Ein Schalt-Element hat nur **eine** Randfarbe für beide Zustände; den
  Zustand also über Fläche, Text und Symbol zeigen. Namen kurz halten: Wenn Überschrift und Symbol schon „Licht“
  oder „Steckdose“ sagen, gehört das nicht noch einmal in den Text.
- **Befehlsvariablen** (der Wert bleibt nicht stehen, z. B. „Steuerung“ eines Mähroboters): `IPSValueButton` mit
  gleichen Farben für beide Zustände, sonst leuchtet ein Knopf, der gar nicht aktiv ist. Werte aus der Auswahl
  der Variable nehmen (Profil-Zuordnungen bzw. Optionen der Darstellung); das Modul warnt ab 1.6, wenn ein Wert
  nicht passt. Textvariablen ohne Auswahl eignen sich nicht für Werteknöpfe.
- **Einheiten umrechnen** (z. B. Sekunden → „hh:mm“, dBm → Balken): nicht in IPSView, sondern mit einer
  Hilfsvariable, die ein Ereignis bei jeder Änderung des Quellwerts setzt.
- **Bedienung, die mehrere Geräte zusammenfasst** (z. B. Heizstufen über zwei Kanäle, Raffstore „beschatten“):
  Hilfsvariable mit eigenem Profil und Aktionsskript (`IPS_SetVariableCustomAction`). Im Skript eine Semaphore
  gegen doppeltes Tippen; die Hilfsvariable über Ereignisse auf die Geräte immer dem echten Zustand folgen lassen
  (auch wenn jemand einen Taster benutzt).
- **Popup aus einer Karte:** Karte aus Fläche und Texten, darüber ein durchsichtiger `IPSDetailButton` auf Ebene 4
  in Kartengröße mit `Text2` = Popup-Seite. Das Popup schließt beim Tippen außerhalb.
- **Spalte mit Gerätedaten:** platzsparend untereinander, Gerätename als Überschrift, darunter je Zeile Bezeichnung
  (`IPSTxtLabel`) und Wert (`IPSVarLabel`, `Step` 6).
- **Kurze Zustandstexte in Kästen:** Wo wenig Platz ist (Kästen im Popup, Pillen im Grundriss), statt der
  Profiltexte eigene Zuordnungen verwenden: `IPSVarLabel` mit `Step` 1 und `Associations`, z. B. `false` → „keine“,
  `true` → „erkannt“ (in Akzentfarbe). Das bricht nicht um und hebt den wichtigen Zustand hervor.
- **Grundriss aus Flächen** (einfache Räume wie eine Garage, ab 1.7 empfohlen): statt eines Bildes `IPSShapeRect` auf
  Ebene 1. Wände als gefüllte Rechtecke mit hellem Rand (z. B. Fläche `#5d6862`, Rand `#c8d0ca`, `BW` 1, 18 px
  dick), ein Tor als Rechteck nur mit Rand (`BackColor1` `"#00000000"`) und einer 1 px hohen Mittellinie, Möbel und
  Regale als Rahmen in einem dunkleren Grau mit 1–2 px hohen Linien als Fachböden. Vorteile: kein Bild-Upload,
  gestochen scharf auf jedem Gerät, der Nutzer kann alles im Designer verschieben. Für Räume mit Türschwüngen,
  Treppen oder vielen Möbeln bleibt ein Bild die bessere Wahl.
- **Verlaufs-Popup (Klima, Heizung, Feuchte)**, bewährtes Maß für 560 × 400 (`addPage` mit `kind` `popup`,
  Hintergrund `#1f2622`): Titel bei 20/12,5 (400 × 31, Schrift 18 fett), Untertitel „… · letzte 24 Stunden“ bei
  20/40,5 (Schrift 12, gedämpft); drei Kästen 166 × 64 bei x 20, 197 und 374, y 70 (Fläche `#262e29`, Ecken 10),
  darin Beschriftung bei +12/+6,5 (Schrift 11) und Wert bei +12/+24 (142 × 34, Schrift 20 fett, `Step` 6, Farbe der
  Reihe); Legende bei y 146,5 (je ein 16 × 3-Strich bzw. 14 × 12-Kästchen für Bänder); Diagramm
  `IPSWidgetIPSViewChart` 544 × 222 bei 8/170 mit `showlegend` `"false"`, `showaxes` `"0"` (beide Achsen),
  `dynamicscaling` `"true"`. Im Diagramm-Medium zwei Linien auf `side` `left`/`right` (z. B. Temperatur und
  Feuchte) und ein Zustand als Band (`"type":"bool"`, `fillColor` dunkel, `title` `" "`), z. B. Lüfter an,
  Bewegung erkannt oder Ventil offen. Auslöser: Pille im Grundriss mit durchsichtigem `IPSDetailButton` darüber.
  Mit `copyPage` und `replaceIds` lässt sich ein fertiges Popup für den nächsten Raum übernehmen.
- **Warnfläche hinter einem Text:** ein schreibgeschütztes `IPSToggleButton` ohne Text auf eine boolesche Variable
  („Warnung aktiv“), `BackColor1` = Warnfarbe, `BackColor2` = normale Fläche, darüber auf höherer Ebene der Text
  (`IPSVarLabel` auf eine Textvariable mit der Empfehlung). So färbt sich der Kasten nur, wenn es wichtig ist.

## 8. HTML-Boxen

`IPSHTMLBox` zeigt das HTML einer Stringvariable. Für Inhalte, die IPSView-Elemente nicht abbilden (z. B.
Verlaufslinien), ein Symcon-Skript das HTML erzeugen lassen. Damit es auf allen Geräten passt: Größen in
`min(<x>vw, <y>vh)` angeben, bezogen auf die Boxgröße (z. B. bei einer Box 580 × 150: 15 px →
`min(2.586vw, 10vh)`), `overflow:hidden`, Hintergrund passend zur Karte.

## 9. Smartphones

Möglichkeiten für eine Smartphone-Darstellung:

1. Eigene Ansicht im Hochformat (einfach, unabhängig).
2. **Bedingte alternative Hauptseite** in derselben Ansicht: `addPage` mit `kind: alternateMain` und Bedingungen in
   `values`, z. B. `{"ConditionWidth":"<700"}`. Mindestens `ConditionWidth`, `ConditionHeight` oder
   `ConditionConfig` muss gesetzt sein; `ConditionOrientation` allein reicht nicht. Bei mehreren Kandidaten gewinnt
   der letzte passende (nach `Position`).
3. `ResizeOption` 6 bei Container-Seiten, damit Inhalte auf die Containerbreite skaliert werden.

## 10. Eigene wiederverwendbare Elemente (CustomControls)

Für gleichartige Karten (z. B. eine Raumkarte pro Raum): eine Definitionsseite mit `IsCustomControl: true` und
den inneren Elementen; öffentliche Eigenschaften über `CustomProperties` an den inneren Elementen
(Property-Ident → öffentlicher Name, z. B. `{"ID":"WertID","Suffix":"Einheit"}`); Instanzen als
`IPSCustomControl` mit `Text1` = Name der Definitionsseite und Werten in `Widget` (öffentliche Namen klein, Werte
als Text). Das Modul legt Definitionsseiten derzeit nicht über `addPage` an; dafür eine im Designer angelegte
Definition verwenden oder den Nutzer bitten, eine anzulegen.

## 11. Bekannte Stolperfallen

| Beobachtung | Ursache | Lösung |
|---|---|---|
| Container bleibt leer | Seite ohne `PopupWidth`/`PopupHeight` | Größe setzen (`setPage`) |
| Einheit fehlt oder Zahl statt Text (z. B. „4“ statt „geparkt“) | `Step` 0 nutzt das Profil nicht | `Step` 6 setzen (oder `Suffix`/`Digits` von Hand) |
| Zahl ohne Nachkommastellen („8 °C“ statt „8,4 °C“) | bei `Step` 0 ist `Digits` standardmäßig 0 | `Digits` setzen, z. B. 1 |
| Wertanzeige leer | `Step` 100 bei einem `IPSVarLabel` | `Step` weglassen (0) oder 6 |
| Text wird abgeschnitten, Einheit fehlt | Feld zu schmal, Text bricht in eine unsichtbare zweite Zeile um | breiter machen, Schrift verkleinern oder kürzere Zuordnungen (`Step` 1); ab 1.7 meldet das Modul solche Felder unter `hints` |
| Hintergrundbild auf dem Handy abgeschnitten | Hintergründe werden nicht skaliert | Bild als `IPSImage` anlegen |
| Änderungen weg | Designer hat danach gespeichert | Designer schließen, Sicherung prüfen |
| App zeigt alten Stand | Zwischenspeicher | `resetCache`, Ansicht in der App neu laden |
| „Position ist verschlüsselt“ | Demo-Lizenz von IPSView | Positionen nur im Designer ändern |
| Diagramm zeigt nur „Chart“ | `Widget.objectid` fehlt oder ist 0 | `objectid` = ID des Diagramm-Objekts |
| Diagramm leer, obwohl archiviert wird | stündliche Aggregate fehlen | `AC_ReAggregateVariable` |
| Seiten plötzlich leer, viele Änderungen weg | alter Designer-Tab hat gespeichert (`externalChange`) | Sicherung mit `restore` zurückspielen, Designer frisch öffnen |
| Symbol fehlt, Prüfung meldet „Bild … fehlt“ | Bildkennung falsch abgeschrieben oder Bild beim Übertragen beschädigt | `"ref:Name"` verwenden; Bild kleiner machen und neu aufnehmen |
| Unterlängen abgeschnitten („g“ in „geparkt“), zweite Zeile fehlt | Feld zu niedrig für die Schrift | Höhe mindestens 1,7 × Schriftgröße je Zeile (das Modul weist ab 1.6.1 darauf hin; 1,5 reicht nicht immer) |
| Element über `Remote.VariableVisible` bleibt unsichtbar | Bindung wirkt nicht bei jedem Typ | schreibgeschütztes `IPSToggleButton` mit zwei Farben verwenden |
| Knopf leuchtet, obwohl er nicht aktiv ist | Werteknopf auf eine Befehlsvariable | gleiche Farben für beide Zustände |
| Skript per MCP läuft falsch, Text erscheint als Ausgabe | Der Skripttext enthält irgendwo `<?php` (z. B. in einem eingebetteten Skript); dann setzt der Server kein `<?php` davor | den Text selbst mit `<?php` beginnen |
| Ereignis ruft das falsche Skript bzw. doppelt auf | `IPS_SetEventScript` bei einem Ereignis unter einem Skript | Ereignis einfach unter das Skript legen: es ruft dann dieses Skript mit `SENDER` „Variable“ und `VARIABLE` auf |
| Ältere Sicherungen fehlen, sehr alte sind noch da (bis 1.5) | Aufräumen sortierte nach Objekt-ID statt nach Datum | ab 1.6 behoben; zusätzlich je Tag eine Sicherung (`BackupKeepDays`) |
| Sicherung von gestern schon weg (bis 1.6.1) | nur die neuesten 20 blieben, an Arbeitstagen entstehen mehr | ab 1.7 bleiben alle der letzten Tage (`BackupKeepAllDays`), begrenzt durch `BackupMaxMB` |
| „Unbekannte Element-Eigenschaft "Widget.…"“ (bis 1.6.1) | einzelne Widget-Werte ließen sich nicht ändern | ab 1.7 möglich; vorher ganzes `Widget` lesen, ändern und zurückschreiben |
| Zustandstext im Kasten bricht um („Keine / Bewegung“) | Profiltext länger als der Kasten | eigene kurze Zuordnungen mit `Step` 1 |

## 12. IPSView 7: neues Format und IPSViewAPI

Der IPSView Designer 7 speichert Ansichten in einem **neuen Format** (natives JSON, `schemaVersion` 1). Ab Version 1.8
bearbeitet das Modul **beide Formate** mit denselben Befehlen. `listViews` zeigt je Ansicht `format` (`"6.5"` oder
`"7"`) und `editable`; `ping` und `describe` zeigen unter `api`, ob die **IPSViewAPI** von IPSView gefunden wurde.

### So arbeitet das Modul im Format 7

- **Lesen** (`outline`, `getControls`, `getPage`, `getView`, `diff`, `backups`) geht immer, auch ohne IPSViewAPI.
- **Ändern** (`apply`, `restore`, `restorePage`, `createView`) geht nur mit IPSViewAPI (Module Store:
  `at.brownson.ipsviewapi`, derzeit Kanal Testing; eine Instanz anlegen). Ohne API wird die Änderung abgelehnt.
- Ablauf beim Ändern: Das Modul liest die Ansicht samt **Revision**, führt die Operationen aus, prüft Verweise
  (Seiten, Bilder, Symcon-Objekte, eindeutige `controlId`), legt wie gewohnt eine **Sicherung** an und speichert
  über `IPSV_ReplaceView` mit dieser Revision. Die API prüft dabei das **Schema**, sperrt die Ansicht kurz und lehnt
  ab, wenn sich die Ansicht inzwischen geändert hat (`REVISION_CONFLICT`). Scheitert das Speichern, ist nichts
  geändert und die Sicherung wird wieder entfernt. Danach: neu lesen und die Änderung neu vorbereiten.
- Ein Probelauf (`dryRun`) prüft nur die eigenen Regeln; die Schema-Prüfung der API läuft erst beim Speichern
  (`schemaChecked` im Ergebnis).
- Die ganze Ansicht (mit Bilddaten) wird nur im Modul verarbeitet, nicht im Gespräch übertragen.
- Die eingebaute Anleitung der API ist über das Modul erreichbar: `{"cmd":"apiDoc","topic":"overview"}`,
  `"index"` listet alle Themen (z. B. `controls/index`, `controls/variable-label`, `controls/energy-flow`,
  `schema/controls/IPSToggleButton`, `details/resources`). **Feldnamen der Elemente dort nachschlagen, nicht raten.**

### Felder im Format 7

| Bereich | Format 6.5 | Format 7 |
|---|---|---|
| Seite | `PageName`, `PageTitle`, `IsPopup`/`IsInline`, `PopupWidth`/`PopupHeight`, `BackColor` | `pageName`, `pageTitle`, `pageType` (`main`/`standard`/`popup`/…), `width`/`height`, `pageColor` |
| Element-ID | `ItemID` | `controlId` (vergibt das Modul; `items` in Befehlen sind controlIds) |
| Bindung | `ID` | `objectId` |
| Lage, Größe | `LocationX/Y`, `Width/Height`, `ItemLayer` | `positionX/Y`, `sizeWidth/Height`, `layer` |
| Schrift | `Font {Size, isBold}` | `font {fontSize, fontBold}` |
| Texte | `Text1`/`Text2` | `properties.text` bzw. `textOn`/`textOff` |
| Bilder | `Image1`/`Image2` | `properties.image` bzw. `imageOn`/`imageOff` |
| Farben | Farbobjekte `ForeColor1` … | Texte in `properties` (`textColor`, `backColorOn` …): `"#RRGGBB"`, `"r;g;b"`, `"ViewColor(42)"` |
| Wertanzeige | `Step` 6 | `properties.valueDisplayType` 6 |
| Container / Menü / Popup | `IPSInlinePage`, `IPSInlineButton`, `IPSDetailButton` | `IPSMenuContainer` (`containerType`, `pageName`), `IPSMenuButton` (`containerContent` …), `IPSPopupButton` (`popupPageName`) |
| Diagramm | `Widget.objectid` | `properties.objectId` (setzt das Modul) |

Komfort im Format 7:

- `addControls`: `{"type":"IPSVarLabel","objectId":44317,"positionX":20,"positionY":50,"sizeWidth":160,"sizeHeight":34,
  "font":{"fontSize":20,"fontBold":true},"valueDisplayType":6,"textColor":"#f5b453"}` – Schlüssel, die keine
  Strukturfelder sind, landen automatisch unter `properties`. `IPSMenuContainer` mit `container`/`page`,
  `IPSMenuButton` mit `page` (und `target`), `IPSPopupButton` mit `page`. Alte Typnamen werden umgesetzt.
- `updateControls`: Punkt-Pfade (`"properties.textColor"`, `"font.fontSize"`, `"remote.visible.objectId"`) oder
  Kurzform (`{"text":"Licht"}`); `null` entfernt einen Wert (zurück auf Style/Vorgabe).
- `setPage`: Seitenfelder im neuen Format (`pageTitle`, `width`, `height`, `pageColor:"#1f2622"`, `resizeOption` …).
- `setView`: Felder von `view.properties`; `"styles.<Schlüssel>"` setzt einen Style (`"#RRGGBB"` wird zum Farbobjekt).
- `addImage`, `ref:`, `copyControls`, `copyPage` (mit `replaceIds`/`replaceText`), `renamePage` (passt Menü-, Popup-
  und Containerverweise an), `restorePage` und `diff` funktionieren wie im Format 6.5.
- Neue `controlId` vergibt das Modul fortlaufend über die ganze Ansicht und hält `properties.nextControlId` aktuell.

### Arbeitsweise (nach der Anleitung von Andreas Brauneis)

- Zuerst `outline` (bzw. mit Seite) lesen, nur betroffene Seiten genauer (`getControls`). Bereits Gelesenes
  wiederverwenden.
- Echte Geräte- und Variablen-IDs über den Symcon-MCP ermitteln, keine Beispiel-IDs übernehmen.
- Andere Inhalte erhalten; nur dokumentierte Felder und Typen verwenden.
- Für Energiefluss, PV, Batterie, Netz: `apiDoc` mit `controls/energy-flow` laden (`IPSFlowLine`, `IPSFlowText`).
- Korrekturen direkt in der genannten Ansicht machen, keine zusätzliche Ansicht zum Testen anlegen.
- **Nicht gleichzeitig im Designer arbeiten** – der Designer nutzt die Sperre der API nicht. Designer-Tab vor dem
  Arbeiten neu laden und danach schließen.
- Nach dem Speichern neu lesen und dem Nutzer sagen, was er im Designer/Client noch prüfen sollte (Navigation,
  Popups, Größenanpassung, Bedienung).

### Bekannt

- Ansichten, die mit einer **frühen Fassung des Designers 7** gespeichert wurden, enthalten Lizenzangaben in
  `properties`, die die API ablehnt (`SCHEMA_VALIDATION_FAILED` bei `/properties`, `licenseKey` …). Abhilfe: die
  Ansicht einmal im aktuellen Designer öffnen und speichern.
- Interne Icons (Bildnummern unter 1.000.000) sind im Format 7 noch nicht erprobt; das Modul weist darauf hin.
- Zum Umstieg: vorher eine **unabhängige Kopie** der Ansicht anlegen (eigene Diagramm-Medien), die alte im Format 6.5
  behalten und nicht im Designer 7 speichern. Umbenannte Typen: `IPSInlineButton` → `IPSMenuButton`,
  `IPSInlinePage` → `IPSMenuContainer`, `IPSDetailButton` → `IPSPopupButton`.

## 13. Grenzen

- Das Modul ist inoffiziell, setzt Symcon 9.1 Rust Edition (Beta) bzw. Symcon 10 (Beta) oder neuer voraus und wurde mit IPSView 6.5 und IPSView 7 (Designer 7.0.0, IPSViewAPI 1.0.0) getestet (zuletzt mit Symcon 10.0).
- Es prüft Aufbau und Verweise, aber nicht das Aussehen. Das muss der Nutzer auf dem Gerät beurteilen.
- Für Element- und Widget-Einstellungen, die hier nicht beschrieben sind: ein im Designer angelegtes Beispiel mit
  `getControls` lesen und dessen Felder übernehmen, statt Felder zu erfinden.
