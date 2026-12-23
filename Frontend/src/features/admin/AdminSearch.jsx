import { Search } from 'lucide-react';
import Input from '../../components/ui/Input.jsx';

const AdminSearch = (props) => (
  <Input type="search" label="Buscar" icon={Search} className="w-full sm:w-64" {...props}/>
);

export default AdminSearch;
