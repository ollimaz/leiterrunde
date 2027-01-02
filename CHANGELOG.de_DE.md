# Änderungen

Was sich für euch ändert. Ältere Versionen: https://github.com/ollimaz/leiterrunde/releases

## 0.0.24 – 2027-01-02

### Neu

- **Termine:** Der neue Menüpunkt „Termine“ zeigt alles, was ansteht, als Liste oder nach Monat. Ein Termin kann sich wiederholen, zum Beispiel an jedem letzten Dienstag im Monat. Einzelne Tage könnt ihr verschieben oder absagen, mit Hinweis.
- **Einladung und Rückmeldung:** Ladet alle ein oder nur einige: nach Name, Rolle oder Status. Wenn ihr wollt, antworten alle mit Ja, Vielleicht oder Nein. Ihr seht, wer kommt und wer noch nicht geantwortet hat, und könnt erinnern. Deine nächsten Termine stehen auch in der Übersicht.
- **Räume und Autos:** Legt eure Gruppenräume und Autos einmal an. Alle in der Leiterrunde können sie buchen, und eine Doppelbuchung lehnt die App ab. Wer buchen und wer den Kalender verwalten darf, legt ihr unter Einstellungen > Berechtigungen fest.
- **Überschneidungen:** Liegen zwei Termine zur gleichen Zeit oder brauchen sie denselben Raum oder dasselbe Auto, warnt die App schon beim Eintragen und nennt den anderen Termin. Auch in Liste, Monat und auf dem Termin selbst siehst du das.
- **Im Nextcloud-Kalender:** Dort erscheinen von selbst zwei Kalender: „Leiterrunde: meine Termine“ mit allem, wozu du eingeladen bist, und „Leiterrunde: weitere Termine“ mit allen anderen, den du bei Bedarf ankreuzt. Sind beide an, siehst du alles genau einmal. Beide kommen auch aufs Handy, wenn es mit deinem Nextcloud-Kalender verbunden ist.

### Behoben

- **Preise ändern sich nicht mehr beim Scrollen:** In allen Leiterrunde-Apps scrollt das Mausrad über einem angeklickten Zahlenfeld jetzt die Seite, statt die Zahl zu verändern.

### Nach dem Update

- Termine, die ihr in der Veranstaltungen-App eingetragen habt, werden übernommen. Hier sehen sie nur die, die sie auch dort sehen konnten. Aktualisiert auch die Veranstaltungen-App auf 0.0.60.

## 0.0.19 – 2027-01-02

### Geändert

- **Zeitaufwand als Balken:** In der Aufgabenliste zeigen ansteigende Balken wie beim Handyempfang, wie viel Zeit eine Aufgabe braucht. Ein Balken heißt wenig, drei heißen viel.
- **Kurze Ansicht:** Ohne „Details anzeigen“ stehen nur noch die Aufgaben und die Personen da, auch beim Drucken.

## 0.0.18 – 2027-01-01

### Neu

- **Aufgabenliste:** Der neue Menüpunkt „Aufgaben“ zeigt, wer was in der Runde macht, mit Erklärung, Zeitaufwand und Personenzahl je Aufgabe. Fügt eure bisherige Liste aus Excel ein oder startet mit der Liste vom Vorjahr. Alles lässt sich ändern: Abschnitte, Reihenfolge, Aufgaben und Zahlen.
- **Reihum eintragen:** Gebt einen Laptop herum. Jede Person tippt auf ihren Namen und übernimmt Aufgaben. Oder ihr erlaubt, dass sich alle mit ihrem eigenen Konto eintragen.
- **Namen in Texten:** Eine Aufgabe kann einen Platzhalter wie `{vorstand}` haben. Die Datenschutzerklärung in der Veranstaltungs-App zeigt dann immer die aktuellen Namen (ab Version 0.0.54). So eine Aufgabe kann nur vergeben, wer die Aufgabenlisten verwaltet.
- **Nextcloud-Gruppe je Aufgabe:** Wer die Aufgabe in der aktuellen Liste hat, ist in der Gruppe und verlässt sie, wenn die Aufgabe abgegeben wird. Die Gruppe wählen Nextcloud-Administratoren aus. Dafür muss das Konto verknüpft sein.
- **Ordner je Aufgabe:** Ein Klick legt für jede Aufgabe einen Ordner in eurem Teamordner an. Die Liste verlinkt ihn, und die Liste vom nächsten Jahr behält ihn.

## 0.0.17 – 2026-12-29

### Neu

- **Gruppen folgen dem Status:** Unter Einstellungen > Personenstatus legen Nextcloud-Administratoren die Nextcloud-Gruppen für jeden Status fest. Eine Person ist in diesen Gruppen, solange sie den Status hat. Wechselt er, fügt die App Gruppen von selbst hinzu und entfernt sie, und Gruppen, die beide Status haben, bleiben. Das gilt auch beim Archivieren, beim CSV-Import und beim Verknüpfen eines Kontos. Im Änderungsprotokoll der Person steht, was sich geändert hat.

## 0.0.16 – 2026-12-25

### Geändert

- **Einstellungen an einem Ort:** Personenspalten, Statuswerte, Konten zuordnen und der CSV-Import stehen jetzt im neuen Menüpunkt „Einstellungen“, nicht mehr im Menü „Aktionen“ bei den Personen.
- **Geburtstage bei den Personen:** Die Geburtstage sind jetzt eine zweite Ansicht unter „Personen“.
- Alte Links und Lesezeichen funktionieren weiter.

### Behoben

- Die App lässt sich jetzt auch auf einer ganz neuen Nextcloud 29, 30, 31 oder 32 installieren. Bisher brach das mit einem Fehler ab. Wer die App schon nutzt, war davon nicht betroffen.
