# AI Assistant

Asistenti përdor `POST /api/assistant/chat` dhe `HotelAssistantService`.
Disponueshmëria, katalogu, shërbimet dhe informacioni i hotelit duhet të
verifikohen nga tools dhe databaza; modeli nuk duhet të shpikë të dhëna.

## Siguria

- API key lexohet vetëm nga `.env` dhe nuk dërgohet te browser-i.
- Asistenti është read-only dhe nuk kryen rezervime ose pagesa.
- Mesazhet kufizohen në 1,500 karaktere dhe history në 10 turns.
- Endpoint-i kërkon CSRF dhe ka rate limit për session.
- Action URLs filtrohen nga frontend-i dhe output-i vendoset me `textContent`.

## Konfigurimi

Vendos `OPENAI_API_KEY` dhe një model real në `.env`. Mos bëj commit `.env`.
Parametrat `AI_*` në `.env.example` dokumentojnë kufijtë e rekomanduar.

## Verifikimi

```powershell
C:\xampp11\php\php.exe vendor\bin\phpunit --testdox
```

Për çdo ndryshim në tools, testo pyetjet për disponueshmëri me data reale dhe
verifiko që përgjigjja nuk deklaron rezervim të kryer pa veprim real.
