import React from 'react';
import { formatDate } from '../../lib/formatters.js';
import PersonCardHeader from '../users/PersonCardHeader.jsx';
import Button from '../ui/Button.jsx';
import Card from '../ui/Card.jsx';

/**
 * @param {object} props
 * @param {object} props.connection Persona de GET /connections.
 * @param {(connection: object) => void} props.onBreakClick
 * @param {(user: object) => void} props.onBlocked
 */
const ConnectionCard = ({ connection, onBreakClick, onBlocked }) => (
  <Card as="li" className="flex flex-col gap-4 p-6">
    <PersonCardHeader person={connection} onBlocked={onBlocked} />
    <p className="text-small text-ink-muted">Conexión desde el {formatDate(connection.connected_at)}</p>
    <Button
      variant="secondary"
      className="mt-auto self-start"
      aria-label={`Romper conexión: ${connection.name}`}
      onClick={() => onBreakClick(connection)}
    >
      Romper conexión
    </Button>
  </Card>
);

export default ConnectionCard;
