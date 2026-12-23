import React from 'react';
import {Navigate} from 'react-router-dom';
import {Loader2} from 'lucide-react';
import NewProposalForm from './NewProposalForm.jsx';
import NewProposalHeader from './NewProposalHeader.jsx';
import NewProposalInfoBanner from './NewProposalInfoBanner.jsx';
import Card from "../../components/ui/Card.jsx";
import BackButton from "../../components/ui/BackButton.jsx";
import ErrorPage from "../../components/ui/ErrorPage.jsx";

import {useNewProposalPage} from './useNewProposalPage.js';

const NewProposalPage = ({isEdit = false}) => {
  const {state} = useNewProposalPage({isEdit});

  if (state.isLoading) {
    return (
      <div className="flex min-h-loading justify-center py-20">
        <Loader2 aria-hidden="true" className="animate-spin text-accent" size={48}/>
      </div>
    );
  }

  if (state.isNotFound) return <div className="min-h-loading"><ErrorPage/></div>;

  if (state.redirectTo) return <Navigate to={state.redirectTo} replace/>;

  return (
    <div className="min-h-loading">
      <BackButton/>
      <div className="mx-auto flex w-full max-w-3xl flex-col items-center py-8 px-4 sm:px-6 lg:px-8">
        <Card className="w-full p-6 sm:p-10">

          <NewProposalHeader categoryName={state.category.name} isEdit={isEdit}/>

          <div className="w-full">
            <NewProposalForm
              category={state.category}
              initialData={state.proposal}
              isEdit={isEdit}
            />
          </div>

          {!isEdit && <NewProposalInfoBanner/>}
        </Card>
      </div>
    </div>
  );
};

export default NewProposalPage;