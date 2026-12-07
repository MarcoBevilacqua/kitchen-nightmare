# Kitchen Nightmare — mobile app

Expo (React Native + TypeScript) client for the Kitchen Nightmare Laravel API in the repository root.

## Setup

```bash
cd mobile
npm install
cp .env.example .env   # set EXPO_PUBLIC_API_URL to the backend URL
npx expo start         # scan the QR code with Expo Go, or press a / i for an emulator
```

The backend must be running (`docker compose up -d` in the repository root). From a phone or an Android
emulator, `localhost` is the device itself. Use your PC's LAN IP, or `http://10.0.2.2` on the Android emulator.

## Checks

```bash
npm test            # Jest + React Native Testing Library
npm run lint        # expo lint (ESLint)
npm run typecheck   # tsc --noEmit
```

## Layout

- `src/app/`: screens (expo-router, file-based routing)
- `src/api/`: typed API client and response types (mirror the backend Resources)

See `../CLAUDE.md` for the project conventions and `../specs/` for feature specs.
