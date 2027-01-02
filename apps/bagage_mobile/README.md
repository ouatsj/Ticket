# Rakieta Bagage

Application Android de l'agent bagage (rôle 12) : connexion, facturation, envois, bordereau A4, compte.

API par défaut : `https://essaiticket.rakietabus.com/api/bagage`

```
flutter pub get
flutter test
```

APK signé, publié sous `assets/bagage/app/` :

```
scripts/bagage_build_apk.sh
```

Page admin : onglet Agent bagage sur `/home/applications`. Rapprochement du pilote : `/bagage/pilote`.
