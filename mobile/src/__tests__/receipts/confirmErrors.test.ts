/** Spec 002, M1: confirm 422 errors per line. AC-32. */
import { ApiError } from '../../api/client';
import { lineErrors } from '../../receipts/confirmErrors';

describe('lineErrors', () => {
  it('AC-32 maps lines.{id}.* to line ids', () => {
    const error = new ApiError(422, 'Correggi le righe evidenziate.', {
      'lines.01jfaaa.description': ['La descrizione è obbligatoria.'],
      'lines.01jfaaa.line_price': ['Il prezzo è obbligatorio.'],
      'lines.01jfbbb.kind': ['Riga non riconosciuta: convertila in articolo o eliminala.'],
      accepted: ['not a line key'],
    });

    expect(lineErrors(error)).toEqual({
      '01jfaaa': ['La descrizione è obbligatoria.', 'Il prezzo è obbligatorio.'],
      '01jfbbb': ['Riga non riconosciuta: convertila in articolo o eliminala.'],
    });
  });

  it('returns an empty map for anything that is not a 422 ApiError', () => {
    expect(lineErrors(new ApiError(500, 'boom'))).toEqual({});
    expect(lineErrors(new Error('x'))).toEqual({});
    expect(lineErrors(null)).toEqual({});
  });
});
