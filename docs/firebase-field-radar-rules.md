# Regras de Segurança Firebase — Radar de Atividade em Campo (Multi-Tenant)

Quando `VITE_DATA_PROVIDER=firebase` estiver habilitado no ambiente, configure as variáveis abaixo (nunca exponha chaves privadas ou Service Account no frontend):

```env
VITE_DATA_PROVIDER=firebase
VITE_GEOFENCE_RADIUS_METERS=50
VITE_FIREBASE_API_KEY=
VITE_FIREBASE_PROJECT_ID=
VITE_FIREBASE_STORAGE_BUCKET=
VITE_FIREBASE_AUTH_DOMAIN=
VITE_FIREBASE_APP_ID=
```

## Firestore Security Rules (`firestore.rules`)

```javascript
rules_version = '2';
service cloud.firestore {
  match /databases/{database}/documents {
    function isSignedIn() {
      return request.auth != null;
    }

    function sameCompany(companyId) {
      return isSignedIn() && string(request.auth.token.company_id) == companyId;
    }

    function isManager(companyId) {
      return sameCompany(companyId) && request.auth.token.role in ['administrator', 'supervisor', 'root'];
    }

    match /companies/{companyId}/field_agents/{agentId} {
      allow read: if sameCompany(companyId);
      allow write: if sameCompany(companyId) && (
        isManager(companyId) || string(request.auth.token.technician_id) == agentId
      );
    }

    match /companies/{companyId}/route_points/{pointId} {
      allow read: if sameCompany(companyId);
      allow create: if sameCompany(companyId) &&
        request.resource.data.latitude is number &&
        request.resource.data.longitude is number &&
        request.resource.data.latitude >= -90 &&
        request.resource.data.latitude <= 90 &&
        request.resource.data.longitude >= -180 &&
        request.resource.data.longitude <= 180;
      allow update, delete: if false; // Histórico de breadcrumbs imutável
    }

    match /companies/{companyId}/delivery_evidences/{evidenceId} {
      allow read: if sameCompany(companyId);
      allow create: if sameCompany(companyId) &&
        request.resource.data.receiver_role in ['employee', 'owner'] &&
        request.resource.data.facade_photo_url is string &&
        request.resource.data.product_photo_url is string;
      allow update, delete: if false; // Auditoria append-only
    }
  }
}
```

## Firebase Storage Rules (`storage.rules`)

```javascript
rules_version = '2';
service firebase.storage {
  match /b/{bucket}/o {
    // Fotos enviadas diretamente ao perfil do funcionário (sem galeria local).
    match /companies/{companyId}/technicians/{technicianId}/evidences/{fileName} {
      allow read: if request.auth != null && string(request.auth.token.company_id) == companyId;
      allow write: if request.auth != null &&
        string(request.auth.token.company_id) == companyId &&
        request.resource.size < 2 * 1024 * 1024 &&
        request.resource.contentType.matches('image/(jpeg|png|webp)');
      allow delete: if false;
    }

    match /companies/{companyId}/technicians/{technicianId}/avatar/{fileName} {
      allow read: if request.auth != null && string(request.auth.token.company_id) == companyId;
      allow write: if request.auth != null &&
        string(request.auth.token.company_id) == companyId &&
        request.resource.size < 1 * 1024 * 1024 &&
        request.resource.contentType.matches('image/(jpeg|png|webp)');
    }
  }
}
```
