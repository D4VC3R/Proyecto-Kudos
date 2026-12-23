import Button from './Button.jsx';

const ModalButtons = ({ onClose, onConfirm, isPending, confirmText, cancelText = 'Cancelar', isDanger = false }) => (
  <>
    <Button onClick={onClose} disabled={isPending} variant="secondary">{cancelText}</Button>
    <Button onClick={onConfirm} isLoading={isPending} variant={isDanger ? 'danger' : 'primary'}>{confirmText}</Button>
  </>
);

export default ModalButtons;
