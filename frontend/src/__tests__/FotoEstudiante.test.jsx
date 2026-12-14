import { fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import api from '../services/api';
import FotoEstudiante from '../components/estudiantes/FotoEstudiante';

vi.mock('../services/api', () => ({
  default: { get: vi.fn(), post: vi.fn() },
}));

vi.mock('../components/estudiantes/RecortadorFoto', () => ({
  default: ({ imagen, ajusteInicial, onConfirmar, onCancelar }) => (
    <div role="dialog" aria-label="Recorte" data-zoom-inicial={ajusteInicial?.zoom}>
      <button onClick={() => onConfirmar(new File([imagen], 'recorte.jpg', { type: 'image/jpeg' }), { recorte: { x: 4, y: 8 }, zoom: 2 })}>
        Confirmar recorte
      </button>
      <button onClick={onCancelar}>Cancelar recorte</button>
    </div>
  ),
}));

describe('requisitos de la foto estudiantil', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    api.get.mockResolvedValue({
      data: { tiene_foto: false, puede_subir_primera_foto: true },
    });
  });

  afterEach(() => vi.unstubAllGlobals());

  it('avisa antes de seleccionar y subir que solo se permite una carga', async () => {
    render(<FotoEstudiante />);

    expect(await screen.findByRole('note')).toHaveTextContent(
      'solo podrás registrar tu fotografía una vez',
    );
    expect(screen.getByText(/exactamente 709 × 709 píxeles/i)).toBeInTheDocument();
    expect(screen.getByText(/30 × 30 mm a 600 PPP/i)).toBeInTheDocument();
    expect(screen.getByText(/Peso del archivo: máximo 5 MB/i)).toBeInTheDocument();
  });

  it('ofrece subir foto en el recuadro y valida el archivo seleccionado', async () => {
    render(<FotoEstudiante />);

    const selector = await screen.findByLabelText('Subir foto');
    expect(selector).toHaveAttribute('type', 'file');
    expect(selector).toHaveAttribute('accept', '.jpg,.jpeg,.png');
    expect(screen.getByText('Sin fotografía').closest('label')).toHaveAttribute('for', selector.id);

    fireEvent.change(selector, {
      target: { files: [new File(['contenido'], 'documento.txt', { type: 'text/plain' })] },
    });

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Selecciona una fotografía JPG, JPEG o PNG.',
    );
  });

  it('conserva el recorte anterior al cancelar y solo sube el último recorte confirmado', async () => {
    class ImagenDePrueba {
      naturalWidth = 900;
      naturalHeight = 900;

      set src(_url) {
        queueMicrotask(() => this.onload());
      }
    }
    class URLDePrueba extends URL {
      static createObjectURL = vi.fn()
        .mockReturnValueOnce('blob:lectura-1')
        .mockReturnValueOnce('blob:imagen-1')
        .mockReturnValueOnce('blob:recorte-1')
        .mockReturnValueOnce('blob:ajuste-1')
        .mockReturnValueOnce('blob:lectura-2')
        .mockReturnValueOnce('blob:imagen-2')
        .mockReturnValueOnce('blob:lectura-3')
        .mockReturnValueOnce('blob:imagen-3')
        .mockReturnValue('blob:recorte-3');
      static revokeObjectURL = vi.fn();
    }
    vi.stubGlobal('Image', ImagenDePrueba);
    vi.stubGlobal('URL', URLDePrueba);
    api.post.mockResolvedValue({ data: { tiene_foto: true, foto_valida: true } });
    render(<FotoEstudiante />);

    const seleccionar = (nombre, etiqueta, type = 'image/jpeg') => {
      fireEvent.change(screen.getByLabelText(etiqueta), {
        target: { files: [new File(['contenido'], nombre, { type })] },
      });
    };
    const vistaPrevia = () => screen.getByAltText('Vista previa de la fotografía seleccionada');

    await screen.findByLabelText('Subir foto');
    seleccionar('primera.jpg', 'Subir foto');
    fireEvent.click(await screen.findByRole('button', { name: 'Confirmar recorte' }));
    expect(vistaPrevia()).toHaveAttribute('src', 'blob:recorte-1');

    fireEvent.click(screen.getByRole('button', { name: 'Registrar fotografía' }));
    fireEvent.click(screen.getByRole('button', { name: 'Volver a la vista previa' }));
    fireEvent.click(screen.getByRole('button', { name: 'Ajustar recorte' }));
    expect(screen.getByRole('dialog', { name: 'Recorte' })).toHaveAttribute('data-zoom-inicial', '2');
    expect(URLDePrueba.createObjectURL.mock.lastCall[0].name).toBe('primera.jpg');
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar recorte' }));
    expect(vistaPrevia()).toHaveAttribute('src', 'blob:recorte-1');

    const selector = screen.getByLabelText('Seleccionar otra foto');
    const abrirSelector = vi.spyOn(selector, 'click');
    fireEvent.click(screen.getByRole('button', { name: 'Cambiar foto' }));
    expect(abrirSelector).toHaveBeenCalledOnce();

    seleccionar('invalida.txt', 'Seleccionar otra foto', 'text/plain');
    expect(await screen.findByRole('alert')).toHaveTextContent('Selecciona una fotografía JPG, JPEG o PNG.');
    expect(vistaPrevia()).toHaveAttribute('src', 'blob:recorte-1');

    seleccionar('segunda.jpg', 'Seleccionar otra foto');
    fireEvent.click(await screen.findByRole('button', { name: 'Cancelar recorte' }));
    expect(vistaPrevia()).toHaveAttribute('src', 'blob:recorte-1');

    seleccionar('tercera.jpg', 'Seleccionar otra foto');
    fireEvent.click(await screen.findByRole('button', { name: 'Confirmar recorte' }));
    expect(vistaPrevia()).toHaveAttribute('src', 'blob:recorte-3');
    const ultimoRecorte = URLDePrueba.createObjectURL.mock.lastCall[0];
    fireEvent.click(screen.getByRole('button', { name: 'Registrar fotografía' }));
    expect(api.post).not.toHaveBeenCalled();

    const confirmacion = screen.getByRole('dialog', { name: 'Confirma tu fotografía' });
    fireEvent.click(within(confirmacion).getByRole('button', { name: 'Confirmar y subir' }));
    expect(api.post).toHaveBeenCalledOnce();
    const fotoEnviada = api.post.mock.calls[0][1].get('foto');
    expect(fotoEnviada).toBe(ultimoRecorte);
    await screen.findByText('Fotografía registrada correctamente.');
  });
});
