/** Spec 002, M4: quantity with its source label. AC-35. */
import { render, screen } from '@testing-library/react-native';

import { QuantityText } from '../../components/receipts/QuantityText';

describe('QuantityText', () => {
  it('AC-35 shows stimata as text and — with quantità sconosciuta', async () => {
    await render(<QuantityText quantity="0.500" unit="kg" source="estimated" />);
    expect(screen.getByText('0,5 kg')).toBeOnTheScreen();
    expect(screen.getByText('stimata')).toBeOnTheScreen();

    await render(<QuantityText quantity={null} unit={null} source="unknown" />);
    expect(screen.getByText('—')).toBeOnTheScreen();
    expect(screen.getByText('quantità sconosciuta')).toBeOnTheScreen();
  });

  it('AC-35 shows inserita da te, and no label for a printed quantity', async () => {
    await render(<QuantityText quantity="2.000" unit="piece" source="user_entered" />);
    expect(screen.getByText('inserita da te')).toBeOnTheScreen();

    await render(<QuantityText quantity="3.000" unit="piece" source="explicit" />);
    expect(screen.getByText('3 pezzi')).toBeOnTheScreen();
    expect(screen.queryByText('stimata')).not.toBeOnTheScreen();
  });
});
