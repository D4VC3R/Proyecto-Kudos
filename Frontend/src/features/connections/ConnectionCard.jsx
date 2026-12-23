import React from 'react';
import { Link } from 'react-router-dom';
import { formatDate } from '../../lib/formatters.js';
import PersonCardHeader from './PersonCardHeader.jsx';
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';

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
    <div className="mt-auto flex flex-wrap gap-2">
      <Button as={Link} to={`/mensajes/${connection.id}`} aria-label={`Escribir a ${connection.name}`}>
        Escribir
      </Button>
      <Button
        as={Link}
        variant="secondary"
        to={`/conexiones/${connection.id}/que-vemos-juntos`}
        aria-label={`Qué vemos juntos: ${connection.name}`}
      >
        Qué vemos juntos
      </Button>
      <Button
        variant="secondary"
        aria-label={`Romper conexión: ${connection.name}`}
        onClick={() => onBreakClick(connection)}
      >
        Romper conexión
      </Button>
    </div>
  </Card>
);

export default ConnectionCard;
