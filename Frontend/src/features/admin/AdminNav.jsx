import { useLocation } from 'react-router-dom';
import { FileText, Flag, LayoutGrid, ListOrdered, Target, Users } from 'lucide-react';
import Tabs from '../../components/ui/Tabs.jsx';

const items = [
  { label: 'Usuarios', to: '/admin/users', icon: Users },
  { label: 'Propuestas', to: '/admin/proposals', icon: FileText },
  { label: 'Categorías', to: '/admin/categories', icon: LayoutGrid },
  { label: 'Ítems', to: '/admin/items', icon: Target },
  { label: 'Listas', to: '/admin/lists', icon: ListOrdered },
  { label: 'Reportes', to: '/admin/reports', icon: Flag },
].map((item) => ({ ...item, id: item.to }));

const AdminNav = () => {
  const { pathname } = useLocation();
  const activeId = items.find(({ to }) => pathname === to || pathname.startsWith(`${to}/`))?.id;

  return <Tabs items={items} activeId={activeId} label="Secciones de administración" />;
};

export default AdminNav;
