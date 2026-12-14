/**
 * The only module that imports the picker libraries (mocked in tests).
 * Each function returns the chosen file, or `null` when the user cancelled.
 * Option and field names checked in the installed typings: expo-image-picker 58 (`mediaTypes: 'images'`,
 * asset `fileName` / `mimeType` / `fileSize`, all optional) and expo-document-picker 58
 * (`type`, asset `name` / `mimeType` / `size`).
 */
import * as DocumentPicker from 'expo-document-picker';
import * as ImagePicker from 'expo-image-picker';

import type { PickedFile } from '../api/types';
import { ACCEPTED_MIME_TYPES } from './limits';
import { strings } from '../i18n/it';

/** 0.8 keeps a camera JPEG well under the 5 MB limit while staying readable. */
const PHOTO_QUALITY = 0.8;

/** Turns an image-picker result into a `PickedFile`; the asset fields are optional, so each has a fallback. */
function fromImageResult(result: ImagePicker.ImagePickerResult): PickedFile | null {
  // `canceled` is the discriminant of a union: after this check TypeScript knows `assets` exists.
  if (result.canceled) {
    return null;
  }
  const asset = result.assets[0];
  return {
    uri: asset.uri,
    name: asset.fileName ?? 'scontrino.jpg',
    mimeType: asset.mimeType ?? 'image/jpeg',
    size: asset.fileSize ?? 0,
  };
}

/** Opens the camera. Throws an `Error` with a user-facing message when the permission is refused. */
export async function takePhoto(): Promise<PickedFile | null> {
  const permission = await ImagePicker.requestCameraPermissionsAsync();
  if (!permission.granted) {
    throw new Error(strings.receipts.uploadForm.cameraDenied);
  }
  return fromImageResult(await ImagePicker.launchCameraAsync({ mediaTypes: 'images', quality: PHOTO_QUALITY }));
}

/**
 * Opens the photo library (the system picker needs no permission for reading).
 * `Compatible` asks iOS for the most compatible representation, so iPhone HEIC photos arrive as JPEG
 * (HEIC is refused in the MVP).
 */
export async function pickImage(): Promise<PickedFile | null> {
  return fromImageResult(
    await ImagePicker.launchImageLibraryAsync({
      mediaTypes: 'images',
      quality: PHOTO_QUALITY,
      preferredAssetRepresentationMode: ImagePicker.UIImagePickerPreferredAssetRepresentationMode.Compatible,
    }),
  );
}

/** Opens the system file picker for PDFs and images. */
export async function pickDocument(): Promise<PickedFile | null> {
  const result = await DocumentPicker.getDocumentAsync({ type: [...ACCEPTED_MIME_TYPES], copyToCacheDirectory: true });
  if (result.canceled) {
    return null;
  }
  const asset = result.assets[0];
  return {
    uri: asset.uri,
    name: asset.name,
    mimeType: asset.mimeType ?? 'application/octet-stream',
    size: asset.size ?? 0,
  };
}
